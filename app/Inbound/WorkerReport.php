<?php

namespace App\Inbound;

use Carbon\CarbonImmutable;

/** What the Worker still holds in R2, counted by its cron and sent along with the request for the mailbox list. */
final class WorkerReport
{
    /** @param  int  $oldestAge  seconds the oldest waiting email had been waiting at the time of the report */
    public function __construct(
        public readonly int $pending,
        public readonly int $oldestAge,
        public readonly int $failed,
        public readonly CarbonImmutable $at,
    ) {}

    /** From the signed X-Mailroute-Envelope header. Null when there is no usable report in it. */
    public static function decode(string $header): ?self
    {
        $json = $header === '' ? false : base64_decode(strtr($header, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);

        return self::fromArray(is_array($data) ? ['at' => now()->toIso8601String()] + $data : null);
    }

    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data) || ! is_string($data['at'] ?? null)) {
            return null;
        }
        foreach (['pending', 'oldest_age', 'failed'] as $key) {
            if (! is_int($data[$key] ?? null) || $data[$key] < 0) {
                return null;
            }
        }

        return new self($data['pending'], $data['oldest_age'], $data['failed'], CarbonImmutable::parse($data['at']));
    }

    /** @return array{pending: int, oldest_age: int, failed: int, at: string} */
    public function toArray(): array
    {
        return ['pending' => $this->pending, 'oldest_age' => $this->oldestAge, 'failed' => $this->failed, 'at' => $this->at->toIso8601String()];
    }

    /** Too old to say anything about the present. */
    public function stale(): bool
    {
        return $this->at->lt(now()->subMinutes(WorkerStatus::SILENT_AFTER_MINUTES));
    }

    /** Mail is waiting longer than a few rounds of the cron, so something is in its way. */
    public function held(): bool
    {
        return $this->pending > 0 && $this->oldestAge > WorkerStatus::SILENT_AFTER_MINUTES * 60;
    }
}
