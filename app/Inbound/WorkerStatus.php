<?php

namespace App\Inbound;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What is known about the Cloudflare Worker. Its cron asks for the mailbox list every 5 minutes, so that
 * request is the sign of life. Mail in the database says nothing: a quiet day looks like a broken Worker.
 *
 * Kept in `settings`, not in the cache, so clearing the cache does not turn into "never connected".
 */
class WorkerStatus
{
    /** Three missed rounds of the cron. */
    public const SILENT_AFTER_MINUTES = 15;

    private const SEEN_KEY = 'inbound_worker_seen_at';

    private const REPORT_KEY = 'inbound_worker_report';

    public function __construct(private readonly SignatureVerifier $signatures) {}

    /**
     * Never throws: the Worker needs its answer more than we need the time.
     *
     * @param  ?WorkerReport  $report  null from an older Worker and from lookups; the last report then stays
     */
    public function markSeen(?WorkerReport $report = null): void
    {
        try {
            $this->write(self::SEEN_KEY, now()->toIso8601String());
            if ($report) {
                $this->write(self::REPORT_KEY, $report->toArray());
            }
        } catch (Throwable $e) {
            Log::warning('The Worker contact was not recorded', ['exception' => $e::class]);
        }
    }

    public function lastSeen(): ?CarbonImmutable
    {
        $value = $this->read(self::SEEN_KEY);

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }

    public function report(): ?WorkerReport
    {
        return WorkerReport::fromArray($this->read(self::REPORT_KEY));
    }

    /** off: no secret set. never: no signed request yet. Otherwise connected or disconnected. */
    public function state(): string
    {
        if (! $this->signatures->configured()) {
            return 'off';
        }

        $seen = $this->lastSeen();

        return match (true) {
            $seen === null => 'never',
            $seen->lt(now()->subMinutes(self::SILENT_AFTER_MINUTES)) => 'disconnected',
            default => 'connected',
        };
    }

    /** Past the cache of Setting::get(), which can be a minute behind. */
    private function read(string $key): mixed
    {
        return Setting::find($key)?->value;
    }

    private function write(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
