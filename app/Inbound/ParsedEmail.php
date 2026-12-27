<?php

namespace App\Inbound;

final class ParsedEmail
{
    /**
     * @param  list<string>  $references
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $replyTo
     * @param  list<array{filename: string, content_type: string, content_id: ?string, path: string, size: int}>  $attachments
     */
    public function __construct(
        public readonly ?string $messageId,
        public readonly ?string $inReplyTo,
        public readonly array $references,
        public readonly ?string $fromEmail,
        public readonly ?string $fromName,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $replyTo,
        public readonly ?string $subject,
        public readonly ?string $text,
        public readonly ?string $html,
        public readonly ?string $snippet,
        public readonly ?string $authResults,
        /** Newsletter, notification or auto-reply, going by its headers. */
        public readonly bool $isAutomated,
        public readonly array $attachments,
    ) {}
}
