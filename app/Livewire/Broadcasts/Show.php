<?php

namespace App\Livewire\Broadcasts;

use App\Broadcasts\BroadcastLauncher;
use App\Models\Broadcast;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Broadcast')]
class Show extends Component
{
    use WithPagination;

    public Broadcast $broadcast;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $search = '';

    public function boot(): void
    {
        $this->authorize('view_broadcasts');
    }

    public function mount(Broadcast $broadcast): void
    {
        $this->broadcast = $broadcast;
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function refreshCounters(): void
    {
        $this->broadcast->refresh();
    }

    public function pause(BroadcastLauncher $launcher): void
    {
        $this->authorize('manage_broadcasts');
        $launcher->pause($this->broadcast);
        $this->broadcast->refresh();
        $this->dispatch('toast', message: 'Broadcast paused. Email yang sudah masuk antrean tetap terkirim.');
    }

    public function resume(BroadcastLauncher $launcher): void
    {
        $this->authorize('manage_broadcasts');
        $launcher->resume($this->broadcast);
        $this->broadcast->refresh();
        $this->dispatch('toast', message: 'Broadcast dilanjutkan');
    }

    public function cancel(BroadcastLauncher $launcher): void
    {
        $this->authorize('manage_broadcasts');
        $launcher->cancel($this->broadcast);
        $this->broadcast->refresh();
        $this->dispatch('toast', message: 'Broadcast dibatalkan');
    }

    public function render()
    {
        $this->broadcast->refresh();

        $recipients = $this->broadcast->recipients()
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn ($q) => $q->where('address', 'ilike', $term)->orWhere('name', 'ilike', $term));
            })
            ->orderBy('id')
            ->paginate(50);

        return view('livewire.broadcasts.show', [
            'recipients' => $recipients,
            'counts' => $this->broadcast->recipients()
                ->selectRaw('status, count(*) as n')
                ->groupBy('status')
                ->pluck('n', 'status'),
        ]);
    }
}
