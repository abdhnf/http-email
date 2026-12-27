<?php

namespace App\Inbound;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Mime\Address as MimeAddress;
use Throwable;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\IdHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;
use ZBateson\MailMimeParser\Message\IMessagePart;

/**
 * Turns a stored .eml into database-safe values and writes its attachments to disk.
 * Everything in here comes from strangers: lengths are capped and text is made valid for PostgreSQL.
 */
class MimeParser
{
    /** Longer bodies are cut in the database; the .eml keeps the original. */
    private const MAX_BODY_BYTES = 2 * 1024 * 1024;

    private const MAX_PARTS = 200;

    private const MAX_REFERENCES = 50;

    /** Enough for the headers of any real email. */
    private const MAX_HEADER_BYTES = 256 * 1024;

    /** @param  string  $attachmentDirectory  on the local disk; must be empty */
    public function parse(string $rawPath, string $attachmentDirectory): ParsedEmail
    {
        $handle = Storage::disk('local')->readStream($rawPath);
        if (! is_resource($handle)) {
            throw new RuntimeException("The stored email {$rawPath} is missing.");
        }

        try {
            $message = (new MailMimeParser(phpDiContainerConfig: ['maxMessagePartCount' => self::MAX_PARTS]))->parse($handle, false);

            $text = $this->body($message, 'text');
            $html = $this->body($message, 'html');
            $from = $this->addresses($message, 'From')[0] ?? null;

            return new ParsedEmail(
                messageId: $this->ids($message, 'Message-ID')[0] ?? null,
                inReplyTo: $this->ids($message, 'In-Reply-To')[0] ?? null,
                references: array_slice($this->ids($message, 'References'), -self::MAX_REFERENCES),
                fromEmail: $from ? mb_substr($from['email'], 0, 320) : null,
                fromName: $from && $from['name'] !== '' ? mb_substr($from['name'], 0, 255) : null,
                to: $this->formatted($message, 'To'),
                cc: $this->formatted($message, 'Cc'),
                replyTo: $this->formatted($message, 'Reply-To'),
                subject: self::line($message->getSubject()),
                text: $text,
                html: $html,
                snippet: self::snippet($text, $html),
                // The receiving server puts its own result on top; lower ones may be the sender's.
                authResults: $this->rawHeader($message, 'Authentication-Results'),
                isAutomated: self::automated($message),
                attachments: $this->attachments($message, $attachmentDirectory),
            );
        } finally {
            unset($message);
            fclose($handle);
        }
    }

    /** The same answer as parse() gives, from the headers of a stored .eml alone. False when the file is gone. */
    public function isAutomated(string $rawPath): bool
    {
        $handle = Storage::disk('local')->readStream($rawPath);
        if (! is_resource($handle)) {
            return false;
        }

        try {
            $head = (string) stream_get_contents($handle, self::MAX_HEADER_BYTES);
        } finally {
            fclose($handle);
        }

        return self::automated((new MailMimeParser)->parse(preg_split('/\r?\n\r?\n/', $head, 2)[0]."\r\n\r\n", false));
    }

    /** Newsletters and mailing lists, notifications, and auto-replies: nobody waits for an answer. */
    private static function automated(IMessage $message): bool
    {
        $value = fn (string $name) => trim((string) $message->getHeader($name)?->getRawValue());

        return $value('List-Id') !== ''
            || $value('List-Unsubscribe') !== ''
            || preg_match('/\A(bulk|list|junk)\b/i', $value('Precedence')) === 1
            || preg_match('/\A(?!no\b)\w/i', $value('Auto-Submitted')) === 1;
    }

    /** Valid UTF-8 without NUL bytes, which PostgreSQL refuses in text and jsonb. */
    public static function clean(string $value): string
    {
        return str_replace("\0", '', mb_scrub($value, 'UTF-8'));
    }

    /** A header value as one line. */
    public static function line(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', self::clean($value)));

        return $value === '' ? null : $value;
    }

    public static function snippet(?string $text, ?string $html): ?string
    {
        $source = trim((string) $text) !== '' ? $text : self::htmlToText($html);
        $source = trim(preg_replace('/[\s\x{00A0}\x{200B}-\x{200F}\x{034F}\x{FEFF}]+/u', ' ', mb_substr((string) $source, 0, 4000)) ?? '');

        return $source === '' ? null : mb_substr($source, 0, 200);
    }

    public static function htmlToText(?string $html): string
    {
        $html = preg_replace('#<(script|style|head|title)\b[^>]*>.*?</\1\s*>#is', ' ', (string) $html) ?? '';
        $html = preg_replace('#<(br|/p|/div|/tr|/li|/h[1-6])\b[^>]*>#i', "\n", $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace(['/[ \t\x{00A0}]+/u', '/\s*\n\s*\n\s*/u'], [' ', "\n\n"], $text) ?? '');
    }

    /** Reads at most MAX_BODY_BYTES, already converted to UTF-8 by the parser. */
    private function body(IMessage $message, string $kind): ?string
    {
        $stream = $kind === 'html' ? $message->getHtmlStream() : $message->getTextStream();
        if (! $stream) {
            return null;
        }

        $out = '';
        while (! $stream->eof() && strlen($out) < self::MAX_BODY_BYTES) {
            $chunk = $stream->read(65536);
            if ($chunk === '') {
                break;
            }
            $out .= $chunk;
        }

        $out = self::clean(mb_strcut($out, 0, self::MAX_BODY_BYTES, 'UTF-8'));

        return trim($out) === '' ? null : $out;
    }

    /** @return list<array{email: string, name: string}> */
    private function addresses(IMessage $message, string $name): array
    {
        $header = $message->getHeader($name);
        if (! $header instanceof AddressHeader) {
            return [];
        }

        $out = [];
        foreach ($header->getAddresses() as $address) {
            $email = self::line($address->getEmail()) ?? '';
            if ($email !== '') {
                $out[] = ['email' => $email, 'name' => self::line($address->getName()) ?? ''];
            }
        }

        return $out;
    }

    /** @return list<string> "Name <a@b.c>" */
    private function formatted(IMessage $message, string $name): array
    {
        return array_map(function (array $a) {
            try {
                return (new MimeAddress($a['email'], $a['name']))->toString();
            } catch (Throwable) {
                return $a['email']; // not a valid address, still worth showing
            }
        }, $this->addresses($message, $name));
    }

    /** @return list<string> ids without angle brackets */
    private function ids(IMessage $message, string $name): array
    {
        $header = $message->getHeader($name);
        $ids = $header instanceof IdHeader ? $header->getIds() : [];

        return array_values(array_unique(array_filter(array_map(
            // Printable ASCII only: ids are indexed and go back out in reply headers.
            fn ($id) => mb_substr(trim(preg_replace('/[^\x21-\x7E]+/', '', (string) $id), '<>'), 0, 998),
            $ids,
        ), fn ($id) => $id !== '')));
    }

    private function rawHeader(IMessage $message, string $name): ?string
    {
        $value = $message->getHeader($name)?->getRawValue();

        return $value === null ? null : mb_substr((string) self::line($value), 0, 4000);
    }

    /** @return list<array{filename: string, content_type: string, content_id: ?string, path: string, size: int}> */
    private function attachments(IMessage $message, string $directory): array
    {
        $disk = Storage::disk('local');
        $out = [];

        foreach ($message->getAllAttachmentParts() as $i => $part) {
            // The sender's file name is only ever data; the path uses our own numbering.
            $path = "{$directory}/{$i}.bin";
            $stream = $part->getBinaryContentStream();
            $disk->put($path, '');
            $target = fopen($disk->path($path), 'wb');
            $size = 0;

            try {
                while ($stream && ! $stream->eof()) {
                    $chunk = $stream->read(65536);
                    if ($chunk === '') {
                        break;
                    }
                    if (fwrite($target, $chunk) !== strlen($chunk)) {
                        throw new RuntimeException('Short write while storing an attachment (disk full?).');
                    }
                    $size += strlen($chunk);
                }
            } finally {
                fclose($target);
            }

            $type = strtolower((string) $part->getContentType());
            $out[] = [
                'filename' => $this->filename($part, $i),
                'content_type' => preg_match('#\A[\w.+-]{1,100}/[\w.+-]{1,100}\z#', $type) ? $type : 'application/octet-stream',
                'content_id' => $this->contentId($part),
                'path' => $path,
                'size' => $size,
            ];
        }

        return $out;
    }

    private function filename(IMessagePart $part, int $index): string
    {
        $name = str_replace(['/', '\\'], '_', self::line($part->getFilename()) ?? '');
        if (trim($name, '. ') === '') {
            return 'attachment-'.($index + 1).($part->getContentType() === 'message/rfc822' ? '.eml' : '');
        }
        if (mb_strlen($name) <= 200) {
            return $name;
        }

        $extension = mb_substr(pathinfo($name, PATHINFO_EXTENSION), 0, 20);

        return mb_substr($name, 0, 170).($extension !== '' ? ".{$extension}" : '');
    }

    private function contentId(IMessagePart $part): ?string
    {
        $id = trim(self::line($part->getContentId()) ?? '', '<> ');

        return $id === '' ? null : mb_substr($id, 0, 998);
    }
}
