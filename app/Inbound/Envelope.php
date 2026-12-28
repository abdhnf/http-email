<?php

namespace App\Inbound;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** What the Worker knows about a delivery, from the signed X-Mailroute-Envelope header. */
final class Envelope
{
    public function __construct(
        public readonly string $deliveryId,
        public readonly string $from,
        public readonly string $to,
        public readonly int $size,
        public readonly string $md5,
        public readonly CarbonImmutable $receivedAt,
    ) {}

    /** Null when the header is malformed. */
    public static function decode(string $header): ?self
    {
        $json = base64_decode(strtr($header, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data)) {
            return null;
        }

        // delivery_id becomes part of a file path, so nothing but a UUID may pass.
        $valid = Validator::make($data, [
            'delivery_id' => ['required', 'string', 'uuid'],
            'from' => ['present', 'nullable', 'string', 'max:320'],
            'to' => ['required', 'string', 'max:320'],
            'size' => ['required', 'integer', 'min:0'],
            'md5' => ['required', 'string', 'regex:/\A[0-9a-f]{32}\z/i'],
            'received_at' => ['required', 'string', 'date'],
        ])->passes();

        return $valid ? new self(
            deliveryId: strtolower($data['delivery_id']),
            from: MimeParser::clean((string) $data['from']),
            to: MimeParser::clean($data['to']),
            size: (int) $data['size'],
            md5: strtolower($data['md5']),
            receivedAt: CarbonImmutable::parse($data['received_at'])->utc(),
        ) : null;
    }

    /** Every Worker has names of its own, so a delivery ID used twice cannot overwrite the other's file. */
    public function rawPath(?int $workerId = null): string
    {
        $prefix = $workerId === null ? '' : "w{$workerId}-";

        return "inbound/{$this->receivedAt->format('Y/m')}/{$prefix}{$this->deliveryId}.eml";
    }
}
