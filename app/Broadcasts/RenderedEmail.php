<?php

namespace App\Broadcasts;

/**
 * One rendered message: what goes into `emails.subject/html/text`.
 *
 * $used and $missing list variable names, so the editor can warn about typos
 * before a broadcast goes out.
 */
final readonly class RenderedEmail
{
    /**
     * @param  list<string>  $used
     * @param  list<string>  $missing
     */
    public function __construct(
        public string $subject,
        public ?string $html,
        public ?string $text,
        public array $used = [],
        public array $missing = [],
    ) {}
}
