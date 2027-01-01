<?php

namespace App\Inbound;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The text of a received email as a list of simple blocks, written out in the two kinds of HTML Telegram knows:
 * rich() for sendRichMessage and basic() for sendMessage. Everything in it comes from strangers: only known
 * formatting is kept, and images are left out, because Telegram would fetch them and the sender would notice.
 *
 * @phpstan-type Run array{text: string, marks: array<string, string>}
 */
final class TelegramContent
{
    /** Telegram takes 32768 characters and 500 blocks; the rest is for the header around the email. */
    private const MAX_CHARS = 30000;

    private const MAX_BLOCKS = 400;

    private const MAX_COLUMNS = 20;

    private const MAX_URL = 2000;

    private const MARKS = [
        'b' => 'b', 'strong' => 'b', 'th' => 'b', 'i' => 'i', 'em' => 'i', 'u' => 'u', 'ins' => 'u',
        's' => 's', 'strike' => 's', 'del' => 's', 'code' => 'code', 'tt' => 'code', 'kbd' => 'code',
    ];

    private const SKIP = ['head', 'style', 'script', 'title', 'template', 'noscript', 'svg', 'object', 'iframe', 'select', 'textarea', 'button'];

    private const BLOCKS = [
        'p', 'div', 'table', 'tr', 'td', 'th', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre',
        'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'figure', 'figcaption', 'address', 'center', 'form', 'fieldset', 'caption',
    ];

    /** Cut off because it is longer than Telegram takes. */
    public bool $truncated = false;

    /** @var list<array{type: string, quote: bool, runs: list<Run>, list?: list<array{id: int, number: ?int}>, rows?: list<list<list<Run>>>}> */
    private array $blocks = [];

    /** @var list<Run> the paragraph being written */
    private array $runs = [];

    private int $chars = 0;

    private int $blockCount = 0;

    private int $lists = 0;

    /** @var list<array{id: int, number: ?int}> the lists around the current item */
    private array $listPath = [];

    private bool $itemStarted = false;

    private bool $quote = false;

    private bool $pre = false;

    private string $type = 'p';

    private function __construct() {}

    public static function of(?string $html, ?string $text): self
    {
        if (trim((string) $html) !== '') {
            $content = self::fromHtml($html);
            if (! $content->isEmpty()) {
                return $content;
            }
        }

        return self::fromText((string) $text);
    }

    public static function fromHtml(string $html): self
    {
        $content = new self;
        $document = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        $content->children($document, []);
        $content->flush();

        return $content;
    }

    public static function fromText(string $text): self
    {
        $content = new self;
        $lines = preg_split('/\R/u', $text) ?: [];
        foreach ($lines as $line) {
            $quoted = preg_match('/\A\s*>/', $line) === 1;
            $line = $quoted ? preg_replace('/\A(\s*>)+ ?/', '', $line) : $line;
            if ($quoted !== $content->quote || trim($line) === '') {
                $content->flush();
            }
            $content->quote = $quoted;
            if (trim($line) !== '') {
                $content->text($line, []);
                $content->lineBreak();
            }
        }
        $content->flush();

        return $content;
    }

    public function isEmpty(): bool
    {
        return array_filter($this->blocks, fn ($b) => $b['type'] !== 'hr') === [];
    }

    /** For sendRichMessage. */
    public function rich(): string
    {
        $out = '';
        $open = []; // the lists that are open, outermost first

        foreach ($this->grouped() as $group) {
            if ($group[0]['quote']) {
                $out .= $this->closeLists($open);
                $long = array_sum(array_map(fn ($b) => self::length($b['runs']), $group)) > 300 || count($group) > 4;
                $out .= ($long ? '<blockquote expandable>' : '<blockquote>').str_replace("\n", '<br>', $this->plainBlocks($group)).'</blockquote>';

                continue;
            }
            foreach ($group as $block) {
                if ($block['type'] === 'li') {
                    $out .= $this->openItem($open, $block['list']).self::inline($block['runs'], '<br>');

                    continue;
                }
                $out .= $this->closeLists($open).match ($block['type']) {
                    'h' => '<h4>'.self::inline($block['runs'], ' ').'</h4>',
                    'pre' => '<pre>'.e(self::plain($block['runs'])).'</pre>',
                    'hr' => '<hr/>',
                    'table' => '<table bordered compact>'.implode('', array_map(
                        fn ($row) => '<tr>'.implode('', array_map(fn ($cell) => '<td>'.self::inline($cell, ' ').'</td>', $row)).'</tr>', $block['rows'],
                    )).'</table>',
                    default => '<p>'.self::inline($block['runs'], '<br>').'</p>',
                };
            }
        }

        return $out.$this->closeLists($open);
    }

    /** For sendMessage: as many whole blocks as fit in $max visible characters. @return array{0: string, 1: bool} the HTML, and whether anything is missing */
    public function basic(int $max): array
    {
        $out = [];
        foreach ($this->grouped() as $group) {
            $kept = [];
            foreach ($group as $block) {
                $visible = self::units(html_entity_decode(strip_tags($this->plainBlocks([$block])), ENT_QUOTES | ENT_HTML5)) + 2;
                if ($visible > $max) {
                    // A single long paragraph is cut instead of dropped.
                    $part = $kept === [] && $out === [] ? mb_strimwidth(self::plain($block['runs']), 0, max(0, intdiv($max, 2)), '…') : '';
                    if ($part !== '') {
                        $out[] = e($part);
                    }
                    $max = -1;
                    break;
                }
                $max -= $visible;
                $kept[] = $block;
            }
            if ($kept !== []) {
                $html = $this->plainBlocks($kept);
                $out[] = $kept[0]['quote'] ? "<blockquote expandable>{$html}</blockquote>" : $html;
            }
            if ($max < 0) {
                return [implode("\n\n", $out), true];
            }
        }

        return [implode("\n\n", $out), $this->truncated];
    }

    /** Telegram counts a message in UTF-16 units. */
    public static function units(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** @param array<string, string> $marks */
    private function children(DOMNode $node, array $marks): void
    {
        foreach ($node->childNodes as $child) {
            if ($this->truncated) {
                return;
            }
            if ($child instanceof DOMText) {
                $this->text($child->data, $marks);
            } elseif ($child instanceof DOMElement) {
                $this->element($child, $marks);
            }
        }
    }

    /** @param array<string, string> $marks */
    private function element(DOMElement $el, array $marks): void
    {
        $tag = strtolower($el->nodeName);
        if (in_array($tag, self::SKIP, true) || self::hidden($el)) {
            return;
        }

        $style = $el->getAttribute('style');
        if (isset(self::MARKS[$tag])) {
            $marks[self::MARKS[$tag]] = '';
        } elseif (preg_match('/font-weight:\s*(bold|[6-9]00)/i', $style)) {
            $marks['b'] = '';
        }

        switch ($tag) {
            case 'br':
                $this->lineBreak();

                return;
            case 'hr':
                $this->flush();
                $this->add(['type' => 'hr', 'quote' => $this->quote, 'runs' => []]);

                return;
            case 'a':
                $url = trim($el->getAttribute('href'));
                if (preg_match('#\Ahttps?://[^\s<>"]+\z#i', $url) && strlen($url) <= self::MAX_URL) {
                    $marks['a'] = $url;
                }
                $this->children($el, $marks);

                return;
            case 'ul':
            case 'ol':
                $this->list($el, $marks, $tag === 'ol');

                return;
            case 'table':
                if ($this->listPath === [] && ! $this->quote && ($rows = $this->dataTable($el, $marks)) !== null) {
                    $this->flush();
                    $this->add(['type' => 'table', 'quote' => false, 'runs' => [], 'rows' => $rows], count($rows));

                    return;
                }
                break;
            case 'blockquote':
                $this->flush();
                $outer = $this->quote;
                $this->quote = true;
                $this->children($el, $marks);
                $this->flush();
                $this->quote = $outer;

                return;
            case 'pre':
                $this->flush();
                $this->pre = true;
                $this->type = 'pre';
                $this->children($el, $marks);
                $this->flush();
                $this->pre = false;
                $this->type = 'p';

                return;
        }

        if (! in_array($tag, self::BLOCKS, true)) {
            $this->children($el, $marks);

            return;
        }

        // A div or a table cell is only a new line, unless the sender set the lines apart.
        $line = in_array($tag, ['div', 'td', 'tr', 'dt', 'dd'], true);
        $line ? $this->newLine() : $this->flush();
        $outer = $this->type;
        if (preg_match('/\Ah[1-6]\z/', $tag)) {
            $this->type = 'h';
            unset($marks['b']);
        }
        $this->children($el, $marks);
        $line ? $this->newLine() : $this->flush();
        $this->type = $outer;
    }

    /** @param array<string, string> $marks */
    private function list(DOMElement $el, array $marks, bool $ordered): void
    {
        $this->flush();
        $id = ++$this->lists;
        $number = $ordered ? max(1, (int) ($el->getAttribute('start') ?: 1)) : null;
        $outerStarted = $this->itemStarted;

        foreach ($el->childNodes as $item) {
            if (! $item instanceof DOMElement || self::hidden($item) || $this->truncated) {
                continue;
            }
            if (strtolower($item->nodeName) !== 'li') {
                $this->element($item, $marks); // old mail clients put a nested list straight into the list

                continue;
            }
            $this->listPath[] = ['id' => $id, 'number' => $number];
            $this->itemStarted = false;
            $this->children($item, $marks);
            $this->flush();
            array_pop($this->listPath);
            $number = $number === null ? null : $number + 1;
        }
        $this->itemStarted = $outerStarted;
    }

    /**
     * Rows of a table that holds data. Most tables in email only place things on the page; those are read as text.
     *
     * @param  array<string, string>  $marks
     * @return list<list<list<Run>>>|null
     */
    private function dataTable(DOMElement $table, array $marks): ?array
    {
        if ($table->getElementsByTagName('table')->length > 0 || $table->getAttribute('role') === 'presentation') {
            return null;
        }
        $framed = (int) $table->getAttribute('border') > 0 || $table->getElementsByTagName('th')->length > 0;
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof DOMElement && in_array(strtolower($td->nodeName), ['td', 'th'], true)) {
                    $framed = $framed || preg_match('/border(-\w+)?:\s*(?!0|none)[^;]*(solid|dashed|dotted|double)/i', $td->getAttribute('style')) === 1;
                    $cells[] = $td;
                }
            }
            if ($cells !== [] && ! self::hidden($tr)) {
                $rows[] = $cells;
            }
        }
        $columns = max([0, ...array_map('count', $rows)]);
        if (! $framed || count($rows) < 2 || $columns < 2 || $columns > self::MAX_COLUMNS) {
            return null;
        }

        return array_map(fn ($cells) => array_map(function (DOMElement $td) use ($marks) {
            // The same walk, with its result kept as one line.
            $cell = new self;
            $cell->chars = $this->chars;
            $cell->element($td, $marks);
            $cell->flush();
            $this->chars = $cell->chars;
            $this->truncated = $this->truncated || $cell->truncated;
            $runs = [];
            foreach ($cell->blocks as $i => $block) {
                $runs = [...$runs, ...($i ? [['text' => ' ', 'marks' => []]] : []), ...$block['runs']];
            }

            return $runs;
        }, $cells), $rows);
    }

    /** What the reader of the email does not see either, such as preview text and the mobile copy of a menu. */
    private static function hidden(DOMElement $el): bool
    {
        return $el->hasAttribute('hidden')
            || preg_match('/display:\s*none|visibility:\s*hidden|mso-hide:\s*all|max-height:\s*0(?![.\d])|(?<![-\w])opacity:\s*0(?![.\d])/i', $el->getAttribute('style')) === 1;
    }

    /** @param array<string, string> $marks */
    private function text(string $text, array $marks): void
    {
        $text = MimeParser::clean($text);

        if (! $this->pre) {
            // Invisible characters pad the preview text of newsletters. One joiner inside an emoji stays.
            $text = preg_replace(
                ['/[\x{200B}\x{034F}\x{FEFF}\x{00AD}\x{2060}]+/u', '/[\s\x{00A0}]+/u', '/(?: ?[\x{200C}-\x{200F}]){2,} ?/u'],
                ['', ' ', ' '],
                $text,
            ) ?? '';
            $last = end($this->runs)['text'] ?? "\n";
            if (preg_match('/\s\z/', $last)) {
                $text = ltrim($text, ' ');
            }
        }
        if ($text === '' || $this->truncated) {
            return;
        }

        $left = self::MAX_CHARS - $this->chars;
        if (mb_strlen($text) > $left) {
            $text = rtrim(preg_replace('/\S*\z/u', '', mb_substr($text, 0, $left)) ?? '');
            $this->truncated = true;
        }
        $this->chars += mb_strlen($text);

        if (isset($marks['code']) || isset($marks['a']) || $this->pre) {
            $this->run($text, isset($marks['code']) ? ['code' => ''] : $marks);

            return;
        }
        // Telegram is told not to look for links itself: it would also find @names and /commands.
        foreach (preg_split('#(https?://[^\s<>"]+[^\s<>"\'.,;:!?)\]])#i', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $part) {
            $this->run($part, $i % 2 && strlen($part) <= self::MAX_URL ? $marks + ['a' => $part] : $marks);
        }
    }

    /** @param array<string, string> $marks */
    private function run(string $text, array $marks): void
    {
        if ($text === '') {
            return;
        }
        $last = array_key_last($this->runs);
        if ($last !== null && $this->runs[$last]['marks'] === $marks) {
            $this->runs[$last]['text'] .= $text;
        } else {
            $this->runs[] = ['text' => $text, 'marks' => $marks];
        }
    }

    /** At most one empty line in a row. */
    private function lineBreak(): void
    {
        if (! str_ends_with(self::plain($this->runs), "\n\n") && $this->runs !== []) {
            $this->run("\n", []);
        }
    }

    private function newLine(): void
    {
        if ($this->runs !== [] && ! str_ends_with(end($this->runs)['text'], "\n")) {
            $this->run("\n", []);
        }
    }

    /** Ends the paragraph. Inside a list item, later paragraphs belong to the same item. */
    private function flush(): void
    {
        $runs = self::trimmed($this->runs);
        $this->runs = [];
        if ($runs === []) {
            return;
        }

        if ($this->listPath === [] || $this->quote) {
            $this->add(['type' => $this->type, 'quote' => $this->quote, 'runs' => $runs]);
        } elseif (! $this->itemStarted || end($this->blocks)['type'] !== 'li') {
            $this->add(['type' => 'li', 'quote' => false, 'runs' => $runs, 'list' => $this->listPath]);
            $this->itemStarted = true;
        } else {
            $last = array_key_last($this->blocks);
            $this->blocks[$last]['runs'] = [...$this->blocks[$last]['runs'], ['text' => "\n", 'marks' => []], ...$runs];
        }
    }

    /** @param array<string, mixed> $block */
    private function add(array $block, int $inner = 0): void
    {
        $this->blockCount += 1 + $inner + (int) ($block['type'] === 'li');
        if ($this->blockCount > self::MAX_BLOCKS) {
            $this->truncated = true;

            return;
        }
        $this->blocks[] = $block;
    }

    /** Neighbours that are both quoted or both not. @return list<non-empty-list<array<string, mixed>>> */
    private function grouped(): array
    {
        $groups = [];
        foreach ($this->blocks as $i => $block) {
            if ($i === 0 || $block['quote'] !== $this->blocks[$i - 1]['quote']) {
                $groups[] = [];
            }
            $groups[count($groups) - 1][] = $block;
        }

        return $groups;
    }

    /** Blocks as lines of text with inline formatting only. @param list<array<string, mixed>> $blocks */
    private function plainBlocks(array $blocks): string
    {
        $out = '';
        foreach ($blocks as $i => $block) {
            $out .= $i === 0 ? '' : ($block['type'] === 'li' && $blocks[$i - 1]['type'] === 'li' ? "\n" : "\n\n");
            $out .= match ($block['type']) {
                'h' => '<b>'.e(self::plain($block['runs'])).'</b>',
                'pre' => '<code>'.e(self::plain($block['runs'])).'</code>',
                'hr' => '──────────',
                'li' => str_repeat('    ', count($block['list']) - 1).(($n = end($block['list'])['number']) === null ? '• ' : "{$n}. ").self::inline($block['runs'], "\n"),
                'table' => implode("\n", array_map(fn ($row) => implode(' | ', array_map(fn ($cell) => self::inline($cell, ' '), $row)), $block['rows'])),
                default => self::inline($block['runs'], "\n"),
            };
        }

        return $out;
    }

    /**
     * @param  list<array{id: int, number: ?int}>  $open
     * @param  non-empty-list<array{id: int, number: ?int}>  $path
     */
    private function openItem(array &$open, array $path): string
    {
        $same = 0;
        while (isset($open[$same], $path[$same]) && $open[$same]['id'] === $path[$same]['id']) {
            $same++;
        }
        $out = $this->closeLists($open, $same);
        if ($same === count($path)) {
            return $out.'</li><li>';
        }
        foreach (array_slice($path, $same) as $list) {
            $open[] = $list;
            $start = $list['number'] > 1 ? ' start="'.$list['number'].'"' : '';
            $out .= $list['number'] === null ? '<ul><li>' : "<ol{$start}><li>";
        }

        return $out;
    }

    /** @param list<array{id: int, number: ?int}> $open */
    private function closeLists(array &$open, int $keep = 0): string
    {
        $out = '';
        while (count($open) > $keep) {
            $out .= array_pop($open)['number'] === null ? '</li></ul>' : '</li></ol>';
        }

        return $out;
    }

    /** @param list<Run> $runs */
    private static function inline(array $runs, string $break): string
    {
        $out = '';
        foreach ($runs as $run) {
            $html = str_replace("\n", $break, e($run['text']));
            foreach ($run['marks'] as $mark => $value) {
                $html = $mark === 'a' ? '<a href="'.e($value).'">'.$html.'</a>' : "<{$mark}>{$html}</{$mark}>";
            }
            $out .= $html;
        }

        return $out;
    }

    /** @param list<Run> $runs */
    private static function plain(array $runs): string
    {
        return implode('', array_column($runs, 'text'));
    }

    /** @param list<Run> $runs */
    private static function length(array $runs): int
    {
        return mb_strlen(self::plain($runs));
    }

    /** @param list<Run> $runs @return list<Run> without space at either end */
    private static function trimmed(array $runs): array
    {
        while ($runs !== [] && ($runs[0]['text'] = ltrim($runs[0]['text'])) === '') {
            array_shift($runs);
        }
        while ($runs !== [] && ($runs[count($runs) - 1]['text'] = rtrim($runs[count($runs) - 1]['text'])) === '') {
            array_pop($runs);
        }

        return $runs;
    }
}
