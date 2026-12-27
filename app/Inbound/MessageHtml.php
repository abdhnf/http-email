<?php

namespace App\Inbound;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** What someone wrote in the reply editor. It comes from a browser, so only known formatting is kept. */
final class MessageHtml
{
    private const MAX_CHARS = 250000;

    private const BLOCKS = ['p', 'h1', 'h2', 'h3'];

    private const PLAIN = ['br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'li', 'blockquote', 'code', 'pre'];

    public static function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(self::MAX_CHARS)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https'])
            ->withAttributeSanitizer(self::alignmentOnly())
            ->allowElement('a', ['href'])
            ->allowElement('ol', ['start'])
            ->allowElement('img', ['src', 'alt', 'width', 'height']);
        foreach (self::BLOCKS as $tag) {
            $config = $config->allowElement($tag, ['style']);
        }
        foreach (self::PLAIN as $tag) {
            $config = $config->allowElement($tag, []);
        }

        return trim((new HtmlSanitizer($config))->sanitize($html));
    }

    public static function isEmpty(string $html): bool
    {
        return self::toText($html) === '' && ! str_contains($html, '<img');
    }

    /** The plain-text part: keeps list markers and the addresses behind links. */
    public static function toText(string $html): string
    {
        $html = preg_replace_callback('#<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)</a>#is', function (array $m) {
            $label = trim(strip_tags($m[2]));

            return in_array($label, [$m[1], preg_replace('#^(mailto:|tel:|https?://)#i', '', $m[1])], true) ? $m[2] : "{$m[2]} ({$m[1]})";
        }, $html) ?? $html;
        $html = preg_replace(['#<li\b[^>]*>#i', '#</(p|h[1-3]|ul|ol|blockquote|pre)\s*>#i'], ['- ', '</$1><br><br>'], $html) ?? $html;

        return MimeParser::htmlToText($html);
    }

    private static function alignmentOnly(): AttributeSanitizerInterface
    {
        return new class implements AttributeSanitizerInterface
        {
            public function getSupportedElements(): ?array
            {
                return null;
            }

            public function getSupportedAttributes(): ?array
            {
                return ['style'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                return preg_match('/\btext-align:\s*(left|center|right|justify)\b/i', $value, $m) ? 'text-align: '.strtolower($m[1]) : null;
            }
        };
    }
}
