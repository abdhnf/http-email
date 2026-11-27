<?php

namespace App\Livewire\Templates;

use App\Models\Template;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Templates')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function boot(): void
    {
        $this->authorize('view_templates');
    }

    public function duplicate(int $id)
    {
        $this->authorize('manage_templates');
        $copy = Template::findOrFail($id)->copy();

        session()->flash('toast', "Template duplicated as \"{$copy->name}\"");

        return $this->redirectRoute('templates.edit', $copy, navigate: true);
    }

    public function delete(int $id): void
    {
        $this->authorize('manage_templates');
        Template::findOrFail($id)->delete();
        $this->dispatch('toast', message: 'Template removed');
    }

    public function updating(string $name): void
    {
        if ($name === 'search') {
            $this->resetPage();
        }
    }

    public function render()
    {
        $templates = Template::query()
            ->when(trim($this->search) !== '', function ($query) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $query->where(fn ($q) => $q->where('name', 'ilike', $term)
                    ->orWhere('subject', 'ilike', $term)
                    ->orWhereRaw('coalesce(variables, \'[]\'::jsonb)::text ilike ?', [$term]));
            })
            ->orderByDesc('updated_at')
            ->paginate(20);

        return view('livewire.templates.index', [
            'templates' => $templates,
            'total' => Template::count(),
        ]);
    }
}
