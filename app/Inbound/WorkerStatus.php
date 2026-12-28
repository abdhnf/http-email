<?php

namespace App\Inbound;

use App\Models\InboundWorker;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What is known about one Cloudflare Worker. Its cron asks for the mailbox list every 5 minutes, so that
 * request is the sign of life. Mail in the database says nothing: a quiet day looks like a broken Worker.
 *
 * Without an InboundWorker this is the built-in one: it signs with MAILROUTE_INBOUND_SECRET, sends no ID and may
 * deliver to every domain. It is kept in `settings`, not in the cache, so clearing the cache does not turn into
 * "never connected".
 */
class WorkerStatus
{
    /** Three missed rounds of the cron. */
    public const SILENT_AFTER_MINUTES = 15;

    private const SEEN_KEY = 'inbound_worker_seen_at';

    private const REPORT_KEY = 'inbound_worker_report';

    private const ALERT_KEY = 'inbound_alert_state';

    public function __construct(public readonly ?InboundWorker $worker = null, private readonly bool $usedCurrentSecret = false) {}

    public function name(): string
    {
        return $this->worker->name ?? 'Built-in Worker';
    }

    /** @return list<string> empty for the built-in Worker, which has no list */
    public function domains(): array
    {
        return $this->worker->domains ?? [];
    }

    /** Whether this Worker may deliver to the domain. */
    public function covers(string $domain): bool
    {
        return $this->worker === null || in_array($domain, $this->worker->domains, true);
    }

    /**
     * Never throws: the Worker needs its answer more than we need the time.
     *
     * @param  ?WorkerReport  $report  null from an older Worker and from lookups; the last report then stays
     */
    public function markSeen(?WorkerReport $report = null): void
    {
        try {
            if ($this->worker) {
                $this->markWorkerSeen($report);

                return;
            }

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
        if ($this->worker) {
            return $this->worker->last_seen_at;
        }
        $value = $this->read(self::SEEN_KEY);

        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }

    public function report(): ?WorkerReport
    {
        return WorkerReport::fromArray($this->worker ? $this->worker->report : $this->read(self::REPORT_KEY));
    }

    /** off: no secret set, or disabled. never: no signed request yet. Otherwise connected or disconnected. */
    public function state(): string
    {
        if ($this->worker ? ! $this->worker->is_active : SignatureVerifier::builtInSecrets() === []) {
            return $this->worker ? 'disabled' : 'off';
        }

        $seen = $this->lastSeen();

        return match (true) {
            $seen === null => 'never',
            $seen->lt(now()->subMinutes(self::SILENT_AFTER_MINUTES)) => 'disconnected',
            default => 'connected',
        };
    }

    /** What InboundAlerts already told about this Worker. @return array<string, mixed> */
    public function alertState(): array
    {
        return (array) ($this->worker ? $this->worker->alert_state : $this->read(self::ALERT_KEY));
    }

    /** @param ?array<string, mixed> $state null forgets it */
    public function putAlertState(?array $state): void
    {
        if ($this->worker) {
            // Only while it is active: it may have been disabled since the check started.
            InboundWorker::active()->whereKey($this->worker->id)->toBase()->update(['alert_state' => $state === null ? null : json_encode($state)]);
        } elseif ($state === null) {
            Setting::whereKey(self::ALERT_KEY)->delete();
        } else {
            $this->write(self::ALERT_KEY, $state);
        }
    }

    private function markWorkerSeen(?WorkerReport $report): void
    {
        $row = InboundWorker::whereKey($this->worker->id)->toBase();
        $row->clone()->update(['last_seen_at' => now()] + ($report ? ['report' => json_encode($report->toArray())] : []));

        if ($this->usedCurrentSecret && ! $this->worker->secret_used_at) {
            // Unless the secret was changed since this request was checked.
            $row->clone()->where('secret', $this->worker->getRawOriginal('secret'))->update(['secret_used_at' => now()]);
        }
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
