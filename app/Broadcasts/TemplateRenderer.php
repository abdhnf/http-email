<?php

namespace App\Broadcasts;

/**
 * Fills "{{ variable }}" placeholders in a template.
 *
 * Deliberately not Blade: templates come from the editor, and Blade::render()
 * would let anyone with template access run @php / @include on the server.
 * Unknown variables render as an empty string and are reported instead.
 */
final class TemplateRenderer
{
    /** {{ name }}, {{ custom.company }} — letters, digits, underscore, one dot. */
    private const PATTERN = '/\{\{\s*([a-zA-Z0-9_]+(?:\.[a-zA-Z0-9_]+)?)\s*\}\}/';

    private const SUBJECT_MAX = 998;

    /**
     * @param  array<string, scalar|null>  $variables
     */
    public function render(string $subject, ?string $html, ?string $text, array $variables): RenderedEmail
    {
        $used = [];
        $missing = [];

        $replace = function (string $content, bool $escape) use ($variables, &$used, &$missing): string {
            $result = preg_replace_callback(
                self::PATTERN,
                function (array $match) use ($variables, $escape, &$used, &$missing): string {
                    $key = $match[1];
                    $used[$key] = true;
                    $value = $this->valueFor($key, $variables);

                    if ($value === null) {
                        $missing[$key] = true;
                        $value = '';
                    }

                    return $escape ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
                },
                $content
            );

            return $result ?? $content;
        };

        return new RenderedEmail(
            subject: $this->subjectLine($replace($subject, false)),
            html: $html !== null ? $replace($html, true) : null,
            text: $text !== null ? $replace($text, false) : null,
            used: array_keys($used),
            missing: array_keys($missing),
        );
    }

    /** @return list<string> variable names used in the given content, in first-seen order */
    public function variables(string $content): array
    {
        preg_match_all(self::PATTERN, $content, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * A subject line cannot contain CR/LF (header injection) and has to fit the column.
     */
    public function subjectLine(string $subject): string
    {
        $clean = trim(preg_replace('/[\r\n]+/', ' ', $subject) ?? $subject);

        return mb_substr($clean, 0, self::SUBJECT_MAX);
    }

    /**
     * @param  array<string, scalar|null>  $variables
     */
    private function valueFor(string $key, array $variables): ?string
    {
        if (array_key_exists($key, $variables)) {
            return $variables[$key] === null ? '' : (string) $variables[$key];
        }

        if (str_starts_with($key, 'custom.')) {
            $inner = substr($key, 7);

            return array_key_exists($inner, $variables) ? (string) ($variables[$inner] ?? '') : null;
        }

        return null;
    }

    /**
     * Values for the editor preview. Same shape the broadcast will pass in, so a
     * template that looks right here renders the same way when sent.
     *
     * @return array<string, string>
     */
    public static function sampleVariables(): array
    {
        return [
            'email' => 'raka@contoh.test',
            'name' => 'Raka Pratama',
            'company' => 'Lumen Nusantara',
            'kota' => 'Bandung',
            'broadcast_name' => 'Newsletter November',
            'unsubscribe_url' => 'https://contoh.test/u/contoh-token',
        ];
    }
}
