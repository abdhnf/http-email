<?php

namespace App\Livewire;

use App\Inbound\WorkerRegistry;
use App\Models\InboundWorker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Inbound Workers')]
class InboundWorkers extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    /** One per line. */
    public string $domains = '';

    /** Shown once, right after it was made. @var array{name: string, id: string, secret: string, renewed: bool}|null */
    #[Locked]
    public ?array $issued = null;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_settings');
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'domains');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $worker = InboundWorker::findOrFail($id);
        $this->editingId = $worker->id;
        $this->name = $worker->name;
        $this->domains = implode("\n", $worker->domains);
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $domains = $this->domainList();
        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('inbound_workers', 'name')->ignore($this->editingId)],
            'domains' => ['required', 'string', 'max:10000', function ($attribute, $value, $fail) use ($domains) {
                if ($domains === []) {
                    $fail('Enter at least one domain.');
                }
                foreach ($domains as $domain) {
                    if (preg_match('/\A(?=.{4,253}\z)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}\z/', $domain) !== 1) {
                        $fail("{$domain} is not a domain. Enter it like example.com.");

                        return;
                    }
                }
            }],
        ], [
            'name.unique' => 'Another Worker already has this name.',
            'domains.required' => 'Enter at least one domain.',
        ]);

        $worker = $this->editingId ? InboundWorker::findOrFail($this->editingId) : new InboundWorker;
        $worker->fill(['name' => $this->name, 'domains' => $domains]);
        $secret = $worker->exists ? null : $worker->renewSecret();

        if ($owner = $worker->saveUnlessTaken()) {
            $this->addError('domains', $this->takenBy($worker, $owner));

            return;
        }

        $this->showForm = false;
        if ($secret !== null) {
            $this->issue($worker, $secret, renewed: false);
        } else {
            $this->dispatch('toast', message: 'Worker updated');
        }
    }

    public function renewSecret(int $id): void
    {
        [$worker, $secret] = DB::transaction(function () use ($id) {
            $worker = InboundWorker::lockForUpdate()->findOrFail($id);
            $secret = $worker->renewSecret();
            $worker->save();

            return [$worker, $secret];
        });

        $this->issue($worker, $secret, renewed: true);
    }

    public function forgetPreviousSecret(int $id): void
    {
        InboundWorker::findOrFail($id)->forceFill(['previous_secret' => null])->save();
        $this->dispatch('toast', message: 'The old secret no longer works');
    }

    public function disable(int $id): void
    {
        InboundWorker::findOrFail($id)->forceFill(['is_active' => false, 'alert_state' => null])->save();
        $this->dispatch('toast', message: 'Worker disabled');
    }

    public function enable(int $id): void
    {
        $worker = InboundWorker::findOrFail($id);
        // What was seen before says nothing about now, and must not count as an outage.
        $worker->forceFill(['is_active' => true, 'last_seen_at' => null, 'report' => null, 'alert_state' => null]);

        if ($owner = $worker->saveUnlessTaken()) {
            $this->dispatch('toast', type: 'error', message: $this->takenBy($worker, $owner));

            return;
        }
        $this->dispatch('toast', message: 'Worker enabled. It connects within 5 minutes.');
    }

    public function closeIssued(): void
    {
        $this->issued = null;
    }

    private function issue(InboundWorker $worker, string $secret, bool $renewed): void
    {
        $this->issued = ['name' => $worker->name, 'id' => $worker->public_id, 'secret' => $secret, 'renewed' => $renewed];
    }

    private function takenBy(InboundWorker $worker, InboundWorker $owner): string
    {
        $shared = implode(', ', array_intersect($worker->domains, $owner->domains));

        return "{$shared} already belongs to {$owner->name}. A domain can have one active Worker.";
    }

    /** @return list<string> */
    private function domainList(): array
    {
        return collect(preg_split('/[\s,;]+/', strtolower($this->domains)))
            ->map(fn (string $domain) => trim($domain, '@.'))
            ->filter(fn (string $domain) => $domain !== '')
            ->unique()->values()->all();
    }

    public function render(WorkerRegistry $registry)
    {
        return view('livewire.inbound-workers', [
            'workers' => $registry->all(),
            'counts' => InboundWorker::withCount('emails')->pluck('emails_count', 'id'),
        ]);
    }
}
