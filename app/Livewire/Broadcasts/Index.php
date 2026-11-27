<?php

namespace App\Livewire\Broadcasts;

use App\Models\Broadcast;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Broadcasts')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function boot(): void
    {
        $this->authorize('view_broadcasts');
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function render()
    {
        $broadcasts = Broadcast::query()
            ->with(['list:id,name', 'template:id,name'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn ($q) => $q->where('name', 'ilike', $term)->orWhere('subject', 'ilike', $term));
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('livewire.broadcasts.index', [
            'broadcasts' => $broadcasts,
            'counts' => Broadcast::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'total' => Broadcast::count(),
        ]);
    }
}
