<?php

namespace App\Http\Controllers;

use App\Http\ApiError;
use App\Inbound\Envelope;
use App\Inbound\WorkerReport;
use App\Inbound\WorkerStatus;
use App\Jobs\ParseInboundEmailJob;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Endpoints for the Cloudflare Worker (workers/inbound). The status codes are a contract:
 * 2xx = delete the stored copy, 404/413/422 = set it aside, anything else = try again later.
 */
class InboundController extends Controller
{
    /** Active addresses, so the Worker can refuse unknown recipients during the SMTP session. */
    public function mailboxes(Request $request, WorkerStatus $worker): JsonResponse
    {
        $worker->markSeen(WorkerReport::decode((string) $request->header('X-Mailroute-Envelope')));

        return response()->json(['mailboxes' => Mailbox::where('is_active', true)->orderBy('address')->pluck('address')]);
    }

    public function store(Request $request): JsonResponse
    {
        $envelope = Envelope::decode((string) $request->header('X-Mailroute-Envelope'));
        if (! $envelope) {
            return ApiError::make(422, 'invalid_envelope', 'The X-Mailroute-Envelope header is malformed.');
        }
        if (InboundEmail::whereKey($envelope->deliveryId)->exists()) {
            return response()->json(['id' => $envelope->deliveryId, 'duplicate' => true]);
        }

        $mailbox = Mailbox::forRecipient($envelope->to);
        if (! $mailbox) {
            return ApiError::make(404, 'mailbox_not_found', 'No active mailbox for this recipient.');
        }

        $max = (int) config('mailroute.inbound_max_bytes');
        if ($envelope->size > $max) {
            return ApiError::make(413, 'email_too_large', 'The email is larger than '.intdiv($max, 1024 * 1024).' MiB.');
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory('inbound/tmp');
        $tmp = 'inbound/tmp/'.Str::uuid().'.eml';

        try {
            [$size, $md5] = $this->copyBody($request, $disk->path($tmp), $max);
            if ($size > $max) {
                return ApiError::make(413, 'email_too_large', 'The email is larger than '.intdiv($max, 1024 * 1024).' MiB.');
            }
            if ($size !== $envelope->size || ! hash_equals($envelope->md5, $md5)) {
                return ApiError::make(500, 'body_mismatch', 'The body does not match the signed size and checksum.');
            }
            if (! $disk->move($tmp, $envelope->rawPath())) {
                return ApiError::make(500, 'storage_failed', 'The email could not be stored.');
            }

            DB::transaction(function () use ($envelope, $mailbox) {
                InboundEmail::create([
                    'id' => $envelope->deliveryId,
                    'mailbox_id' => $mailbox->id,
                    'envelope_from' => $envelope->from,
                    'envelope_to' => $envelope->to,
                    'raw_path' => $envelope->rawPath(),
                    'raw_size' => $envelope->size,
                    'received_at' => $envelope->receivedAt,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // The same delivery arrived twice at once and the other request stored it.
            return response()->json(['id' => $envelope->deliveryId, 'duplicate' => true]);
        } catch (Throwable $e) {
            report($e);

            return ApiError::make(500, 'storage_failed', 'The email could not be stored.');
        } finally {
            $disk->delete($tmp);
        }

        $this->queueParsing($envelope->deliveryId);

        return response()->json(['id' => $envelope->deliveryId], 202);
    }

    /** The email is safe at this point: a failing queue must not make the Worker send it again. */
    private function queueParsing(string $id): void
    {
        try {
            ParseInboundEmailJob::dispatch($id)->afterCommit();
        } catch (Throwable $e) {
            report($e); // inbound:recover picks it up
        }
    }

    /**
     * Stream the body to disk without holding it in memory.
     *
     * @return array{0: int, 1: string} bytes written and their MD5
     */
    private function copyBody(Request $request, string $target, int $max): array
    {
        $in = $request->getContent(true);
        $out = fopen($target, 'wb');
        $hash = hash_init('md5');
        $size = 0;

        try {
            while (! feof($in) && $size <= $max) {
                $chunk = fread($in, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                if (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new \RuntimeException('Short write while storing an inbound email (disk full?).');
                }
                hash_update($hash, $chunk);
                $size += strlen($chunk);
            }
        } finally {
            fclose($out);
        }

        return [$size, hash_final($hash)];
    }
}
