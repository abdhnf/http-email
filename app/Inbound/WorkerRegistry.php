<?php

namespace App\Inbound;

use App\Models\InboundWorker;
use Illuminate\Support\Collection;

/** All Workers that deliver mail here: the built-in one and those added in the dashboard. */
class WorkerRegistry
{
    /** Worst first. */
    private const SEVERITY = ['disconnected', 'never', 'connected'];

    /** @var ?Collection<int, WorkerStatus> */
    private ?Collection $all = null;

    /**
     * For lists: the built-in Worker when it is on or the only one there could be, then the others by name.
     *
     * @return Collection<int, WorkerStatus>
     */
    public function all(): Collection
    {
        return $this->all ??= InboundWorker::orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (InboundWorker $w) => new WorkerStatus($w))
            ->when(
                fn (Collection $workers) => $workers->isEmpty() || SignatureVerifier::builtInSecrets() !== [],
                fn (Collection $workers) => $workers->prepend(new WorkerStatus),
            );
    }

    /** @return Collection<int, WorkerStatus> */
    public function active(): Collection
    {
        return $this->all()->reject(fn (WorkerStatus $w) => in_array($w->state(), ['off', 'disabled'], true))->values();
    }

    /** The active Worker in the worst state; the built-in one, which is off, when none is active. */
    public function worst(): WorkerStatus
    {
        return $this->active()->sortBy(fn (WorkerStatus $w) => array_search($w->state(), self::SEVERITY, true))->first() ?? new WorkerStatus;
    }

    /**
     * The Worker that receives mail for a domain. Only one that has been in contact counts: a secret or a
     * form does not receive anything. The built-in Worker has no list of domains, so it comes last.
     */
    public function for(string $domain): ?WorkerStatus
    {
        return $this->active()
            ->filter(fn (WorkerStatus $w) => $w->lastSeen() !== null && $w->covers($domain))
            ->sortBy(fn (WorkerStatus $w) => $w->worker === null)
            ->first();
    }
}
