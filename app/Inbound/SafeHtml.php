<?php

namespace App\Inbound;

use App\Models\InboundEmail;
use Illuminate\Support\Facades\Storage;

/**
 * The HTML of a received email as a document for a sandboxed iframe (no scripts, no same-origin).
 * The policy blocks everything remote, so a sender cannot see when the email is opened.
 */
final class SafeHtml
{
    /** No SVG: it is a document format, not just an image. */
    private const INLINE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private const MAX_INLINE_BYTES = 5 * 1024 * 1024;

    public static function document(InboundEmail $email, bool $remoteImages = false): string
    {
        $policy = "default-src 'none'; style-src 'unsafe-inline'; form-action 'none'; img-src data:".($remoteImages ? ' https:' : '');

        // First in the document, so it applies to everything the sender wrote.
        return '<!DOCTYPE html><meta charset="utf-8">'
            .'<meta http-equiv="Content-Security-Policy" content="'.$policy.'">'
            .'<meta http-equiv="x-dns-prefetch-control" content="off">'
            .'<meta name="referrer" content="no-referrer"><base target="_blank">'
            .self::withInlineImages($email);
    }

    public static function hasRemoteImages(?string $html): bool
    {
        return preg_match('#(?:\bsrc(?:set)?\s*=|\bbackground\s*=|url\()\s*["\']?\s*(?:https?:)?//#i', (string) $html) === 1;
    }

    private static function withInlineImages(InboundEmail $email): string
    {
        $html = (string) $email->html;
        $budget = self::MAX_INLINE_BYTES;

        foreach ($email->attachments as $attachment) {
            $reference = "cid:{$attachment->content_id}";
            if (! $attachment->content_id || ! str_contains($html, $reference)
                || ! in_array($attachment->content_type, self::INLINE_TYPES, true) || $attachment->size > $budget) {
                continue;
            }

            $budget -= $attachment->size;
            $data = base64_encode((string) Storage::disk('local')->get($attachment->path));
            $html = str_replace($reference, "data:{$attachment->content_type};base64,{$data}", $html);
        }

        return $html;
    }
}
