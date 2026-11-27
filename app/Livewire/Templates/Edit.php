<?php

namespace App\Livewire\Templates;

use App\Broadcasts\TemplateRenderer;
use App\Models\Template;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Edit template')]
class Edit extends Component
{
    public ?Template $template = null;

    public string $name = '';

    public string $subject = '';

    public string $html = '';

    public string $text = '';

    public bool $showText = false;

    /** Where a clicked variable lands: subject, html or text. */
    public string $target = 'html';

    public function boot(): void
    {
        $this->authorize('manage_templates');
    }

    public function mount(?Template $template = null): void
    {
        if ($template?->exists) {
            $this->template = $template;
            $this->name = $template->name;
            $this->subject = (string) $template->subject;
            $this->html = (string) $template->html;
            $this->text = (string) $template->text;
            $this->showText = trim($this->text) !== '';

            return;
        }

        $this->html = "<h1>Halo {{ name }}</h1>\n<p>Ada kabar dari {{ broadcast_name }}.</p>\n<p><a href=\"{{ unsubscribe_url }}\">Berhenti berlangganan</a></p>";
        $this->text = "Halo {{ name }},\n\nAda kabar dari {{ broadcast_name }}.\n\nBerhenti berlangganan: {{ unsubscribe_url }}";
    }

    public function setTarget(string $target): void
    {
        $this->target = in_array($target, ['subject', 'html', 'text'], true) ? $target : 'html';
    }

    public function insert(string $key): void
    {
        $field = $this->target;
        $snippet = '{{ '.$key.' }}';
        $current = $this->{$field};

        if ($field === 'text') {
            $this->showText = true;
        }

        $this->{$field} = $current === '' || str_ends_with($current, ' ') || str_ends_with($current, "\n")
            ? $current.$snippet
            : $current.' '.$snippet;
    }

    public function save()
    {
        $this->authorize('manage_templates');

        $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('templates', 'name')->ignore($this->template?->id)],
            'subject' => ['required', 'string', 'max:998'],
            'html' => ['nullable', 'string', 'required_without:text'],
            'text' => ['nullable', 'string', 'required_without:html'],
        ], [
            'html.required_without' => 'Isi body HTML atau versi teks, minimal salah satu.',
            'text.required_without' => 'Isi body HTML atau versi teks, minimal salah satu.',
        ], ['name' => 'name', 'subject' => 'subject']);

        $template = $this->template ?? new Template;
        $template->fill([
            'name' => trim($this->name),
            'subject' => trim($this->subject),
            'html' => trim($this->html) !== '' ? $this->html : null,
            'text' => trim($this->text) !== '' ? $this->text : null,
            'channel' => 'email',
            'created_by' => $template->created_by ?? auth()->id(),
        ])->save();

        $this->template = $template;

        session()->flash('toast', 'Template saved');

        return $this->redirectRoute('templates.edit', $template, navigate: true);
    }

    public function render()
    {
        $renderer = app(TemplateRenderer::class);
        $customKeys = $this->customKeys();
        $used = $renderer->variables(implode("\n", [$this->subject, $this->html, $this->text]));

        $variables = TemplateRenderer::sampleVariables();
        foreach ($used as $key) {
            $inner = str_starts_with($key, 'custom.') ? substr($key, 7) : $key;
            $variables[$inner] ??= 'contoh '.$inner;
        }

        $preview = $renderer->render(
            $this->subject !== '' ? $this->subject : '(belum ada subjek)',
            trim($this->html) !== '' ? $this->html : null,
            trim($this->text) !== '' ? $this->text : null,
            $variables
        );

        $base = ['email', 'name', 'unsubscribe_url', 'broadcast_name'];
        $unknown = array_values(array_filter(
            $used,
            function (string $key) use ($base, $customKeys) {
                $inner = str_starts_with($key, 'custom.') ? substr($key, 7) : $key;

                return ! in_array($inner, $base, true) && ! in_array($inner, $customKeys, true);
            }
        ));

        return view('livewire.templates.edit', [
            'preview' => $preview,
            'customKeys' => $customKeys,
            'used' => $used,
            'unknown' => $unknown,
            'hasUnsubscribe' => in_array('unsubscribe_url', $used, true),
        ]);
    }

    /** Custom field names present in the contact table, so the editor can offer real ones. */
    private function customKeys(): array
    {
        return Cache::remember('contacts.custom.keys', 60, function () {
            try {
                $rows = DB::select(
                    "select distinct k from contacts, lateral jsonb_object_keys(coalesce(custom, '{}'::jsonb)) as k order by k limit 40"
                );
            } catch (\Throwable) {
                return [];
            }

            return array_map(fn ($row) => (string) $row->k, $rows);
        });
    }
}
