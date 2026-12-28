<?php

namespace App\Http\Controllers;

use App\Http\ApiError;
use App\Inbound\Envelope;
use App\Inbound\WorkerReport;
use App\Inbound\WorkerStatus;
use App\Jobs\ParseInboundEmailJob;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Support\Address;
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
    /** Active addresses in the domains of the Worker, so it can refuse unknown recipients during the SMTP session. */
    public function mailboxes(Request $request): JsonResponse
    {
        $worker = $this->worker($request);
        $worker->markSeen(WorkerReport::decode((string) $request->header('X-Mailroute-Envelope')));

        $addresses = Mailbox::where('is_active', true)->orderBy('address')->pluck('address')
            ->filter(fn (string $address) => $worker->covers(Address::domainOf($address)));

        return response()->json(['mailboxes' => $addresses->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $envelope = Envelope::decode((string) $request->header('X-Mailroute-Envelope'));
        if (! $envelope) {
            return ApiError::make(422, 'invalid_envelope', 'The X-Mailroute-Envelope header is malformed.');
        }
        $worker = $this->worker($request);
        if ($answer = $this->alreadyStored($envelope, $worker)) {
            return $answer;
        }

        $mailbox = Mailbox::forRecipient($envelope->to);
        if (! $mailbox || ! $worker->covers($mailbox->domain())) {
            return ApiError::make(404, 'mailbox_not_found', 'No active mailbox for this recipient.');
        }

        $max = (int) config('mailroute.inbound_max_bytes');
        if ($envelope->size > $max) {
            return ApiError::make(413, 'email_too_large', 'The email is larger than '.intdiv($max, 1024 * 1024).' MiB.');
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory('inbound/tmp');
        $tmp = 'inbound/tmp/'.Str::uuid().'.eml';
        $path = $envelope->rawPath($worker->worker?->id);

        try {
            [$size, $md5] = $this->copyBody($request, $disk->path($tmp), $max);
            if ($size > $max) {
                return ApiError::make(413, 'email_too_large', 'The email is larger than '.intdiv($max, 1024 * 1024).' MiB.');
            }
            if ($size !== $envelope->size || ! hash_equals($envelope->md5, $md5)) {
                return ApiError::make(500, 'body_mismatch', 'The body does not match the signed size and checksum.');
            }
            if (! $disk->move($tmp, $path)) {
                return ApiError::make(500, 'storage_failed', 'The email could not be stored.');
            }

            DB::transaction(function () use ($envelope, $mailbox, $worker, $path) {
                InboundEmail::create([
                    'id' => $envelope->deliveryId,
                    'mailbox_id' => $mailbox->id,
                    'inbound_worker_id' => $worker->worker?->id,
                    'envelope_from' => $envelope->from,
                    'envelope_to' => $envelope->to,
                    'raw_path' => $path,
                    'raw_size' => $envelope->size,
                    'received_at' => $envelope->receivedAt,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // The same delivery arrived twice at once and the other request stored it.
            $answer = $this->alreadyStored($envelope, $worker);
            if ($answer?->isSuccessful()) {
                return $answer;
            }
            $disk->delete($path);

            return $answer ?? ApiError::make(500, 'storage_failed', 'The email could not be stored.');
        } catch (Throwable $e) {
            report($e);

            return ApiError::make(500, 'storage_failed', 'The email could not be stored.');
        } finally {
            $disk->delete($tmp);
        }

        $this->queueParsing($envelope->deliveryId);

        return response()->json(['id' => $envelope->deliveryId], 202);
    }

    private function worker(Request $request): WorkerStatus
    {
        return $request->attributes->get(WorkerStatus::class);
    }

    /** The answer for a delivery ID that is taken. Taken by another Worker, it is not this email, which must not be lost. */
    private function alreadyStored(Envelope $envelope, WorkerStatus $worker): ?JsonResponse
    {
        $email = InboundEmail::find($envelope->deliveryId, ['id', 'inbound_worker_id']);

        return match (true) {
            ! $email => null,
            $email->inbound_worker_id === $worker->worker?->id => response()->json(['id' => $email->id, 'duplicate' => true]),
            default => ApiError::make(422, 'delivery_id_taken', 'Another Worker has used this delivery ID.'),
        };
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
