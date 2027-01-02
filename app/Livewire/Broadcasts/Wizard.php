<?php

namespace App\Livewire\Broadcasts;

use App\Broadcasts\BroadcastLauncher;
use App\Broadcasts\ContactFields;
use App\Broadcasts\RenderedEmail;
use App\Broadcasts\TemplateRenderer;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\Template;
use App\Routing\SendVia;
use App\Support\Address;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('New broadcast')]
class Wizard extends Component
{
    public int $step = 1;

    /** Where a clicked variable lands while writing content. */
    public string $target = 'html';

    /** The preview dialog, for reading the email at a comfortable size. */
    public bool $showPreview = false;

    public array $form = [
        'name' => '',
        'list_id' => null,
        'template_id' => null,
        'from' => '',
        'reply_to' => '',
        'subject' => '',
        'html' => '',
        'text' => '',
        'via' => '',
        'per_minute' => '',
        'schedule_mode' => 'now',
        'scheduled_at' => '',
    ];

    public function boot(): void
    {
        $this->authorize('manage_broadcasts');
    }

    public function mount(): void
    {
        $this->form['name'] = 'Broadcast '.Clock::now()->format('d M Y');
        $this->form['from'] = (string) Setting::get('default_from');
        $this->form['html'] = "<h1>Halo {{ name }}</h1>\n<p>Write your message here.</p>\n"
            .'<p><a href="{{ unsubscribe_url }}">Berhenti berlangganan</a></p>';
    }

    public function updatedFormTemplateId(mixed $value): void
    {
        if (! $value) {
            return;
        }

        $template = Template::find((int) $value);
        if (! $template) {
            return;
        }

        $this->form['subject'] = (string) $template->subject;
        $this->form['html'] = (string) $template->html;
        $this->form['text'] = (string) $template->text;
    }

    public function openPreview(): void
    {
        $this->showPreview = true;
    }

    public function setTarget(string $target): void
    {
        $this->target = in_array($target, ['subject', 'html', 'text'], true) ? $target : 'html';
    }

    public function insert(string $key): void
    {
        $field = $this->target;
        $snippet = '{{ '.$key.' }}';
        $current = (string) $this->form[$field];

        $this->form[$field] = $current === '' || str_ends_with($current, ' ') || str_ends_with($current, "\n")
            ? $current.$snippet
            : $current.' '.$snippet;
    }

    public function next(): void
    {
        $this->validateStep($this->step);

        // The audience check adds an error without throwing, so stop here too.
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->step = min(4, $this->step + 1);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function start()
    {
        try {
            $this->validateAudience();
            $this->validateContent();
            $this->validateDelivery();
        } catch (ValidationException $e) {
            // Send the user back to the step that owns the failing field.
            $field = (string) array_key_first($e->errors());
            $this->step = match (true) {
                str_starts_with($field, 'form.name'), str_starts_with($field, 'form.list_id') => 1,
                in_array($field, ['form.via', 'form.per_minute', 'form.schedule_mode', 'form.scheduled_at'], true) => 3,
                default => 2,
            };

            throw $e;
        }

        $via = SendVia::payload($this->form['via']);
        $broadcast = Broadcast::create([
            'name' => trim($this->form['name']),
            'status' => 'draft',
            'channel' => 'email',
            'template_id' => $this->form['template_id'] ?: null,
            'subject' => trim($this->form['subject']),
            'html' => trim($this->form['html']) !== '' ? $this->form['html'] : null,
            'text' => trim($this->form['text']) !== '' ? $this->form['text'] : null,
            'contact_list_id' => $this->form['list_id'] ?: null,
            'from' => trim($this->form['from']),
            'reply_to' => trim($this->form['reply_to']) !== '' ? [trim($this->form['reply_to'])] : null,
            'route' => isset($via['route']) ? RoutingRule::whereKey($via['route'])->value('name') : null,
            'provider_id' => $via['provider'] ?? null,
            'per_minute' => $this->form['per_minute'] !== '' ? (int) $this->form['per_minute'] : null,
            'window' => (int) Setting::get('broadcast_window') ?: 300,
            'scheduled_at' => $this->scheduledAt(),
            'created_by' => auth()->id(),
        ]);

        app(BroadcastLauncher::class)->start($broadcast);

        session()->flash('toast', $broadcast->status === 'scheduled'
            ? 'Broadcast scheduled for '.Clock::show($broadcast->scheduled_at)
            : 'Broadcast started');

        return $this->redirectRoute('broadcasts.show', $broadcast, navigate: true);
    }

    public function render()
    {
        $audience = $this->audienceCount();
        $preview = $this->preview();

        return view('livewire.broadcasts.wizard', [
            'lists' => ContactList::withCount(['contacts' => fn ($q) => $q->where('status', 'subscribed')])
                ->orderBy('name')
                ->get(),
            'templates' => Template::orderBy('name')->get(),
            'viaOptions' => SendVia::options(),
            'audience' => $audience,
            'preview' => $preview,
            'customKeys' => ContactFields::customKeys(),
            'hasDefaultFrom' => filled(Setting::get('default_from')),
            'reviewSchedule' => $this->reviewSchedule(),
            'reviewBody' => $this->reviewBody(),
        ]);
    }

    /**
     * Delivery time as the review step shows it.
     *
     * @return array{scheduled: bool, label: string, hint: string}
     */
    private function reviewSchedule(): array
    {
        $raw = trim((string) $this->form['scheduled_at']);

        if ($this->form['schedule_mode'] !== 'later' || $raw === '') {
            return ['scheduled' => false, 'label' => 'Send now', 'hint' => 'Starts when you press the button'];
        }

        try {
            $at = Clock::read($raw);
        } catch (Throwable) {
            return ['scheduled' => true, 'label' => $raw, 'hint' => 'Date not recognized'];
        }

        return [
            'scheduled' => true,
            'label' => Clock::show($at, 'd M Y, H:i'),
            'hint' => $at->isFuture() ? 'Waiting for its date' : 'This date has passed',
        ];
    }

    /** Which body versions the campaign actually carries. */
    private function reviewBody(): string
    {
        $html = trim((string) $this->form['html']) !== '';
        $text = trim((string) $this->form['text']) !== '';

        return match (true) {
            $html && $text => 'HTML and text',
            $html => 'HTML',
            $text => 'Text only',
            default => 'Not set',
        };
    }

    /** How many contacts this audience currently reaches. */
    private function audienceCount(): int
    {
        return $this->audienceQuery()->count();
    }

    private function audienceQuery(): Builder
    {
        return Contact::query()
            ->subscribed()
            ->when($this->form['list_id'], fn (Builder $q) => $q->whereHas(
                'lists',
                fn ($q) => $q->where('contact_lists.id', (int) $this->form['list_id'])
            ));
    }

    private function preview(): ?RenderedEmail
    {
        $subject = trim($this->form['subject']);
        $html = trim($this->form['html']);
        $text = trim($this->form['text']);

        if ($subject === '' && $html === '' && $text === '') {
            return null;
        }

        return app(TemplateRenderer::class)->render(
            $subject !== '' ? $subject : '(no subject yet)',
            $html !== '' ? $html : null,
            $text !== '' ? $text : null,
            TemplateRenderer::sampleVariables()
        );
    }

    private function validateStep(int $step): void
    {
        match ($step) {
            1 => $this->validateAudience(),
            2 => $this->validateContent(),
            3 => $this->validateDelivery(),
            default => null,
        };
    }

    private function validateAudience(): void
    {
        $this->validate([
            'form.name' => ['required', 'string', 'max:120'],
            'form.list_id' => ['nullable', 'integer', 'exists:contact_lists,id'],
        ], [], ['form.name' => 'broadcast name', 'form.list_id' => 'list']);

        if ($this->audienceCount() === 0) {
            $this->addError('form.list_id', 'This audience has no subscribed contacts. Import or add some first.');
        }
    }

    private function validateContent(): void
    {
        $this->validate([
            'form.from' => ['required', 'string', 'max:320', function ($attribute, $value, $fail) {
                if (! Address::isValid((string) $value)) {
                    $fail('The From address is not valid.');
                }
            }],
            'form.reply_to' => ['nullable', 'string', 'max:320', function ($attribute, $value, $fail) {
                if ($value !== '' && ! Address::isValid((string) $value)) {
                    $fail('The Reply-To address is not valid.');
                }
            }],
            'form.subject' => ['required', 'string', 'max:998'],
            'form.html' => ['nullable', 'string', 'required_without:form.text'],
            'form.text' => ['nullable', 'string', 'required_without:form.html'],
            'form.template_id' => ['nullable', 'integer', 'exists:templates,id'],
        ], [
            'form.html.required_without' => 'Write an HTML body, a text version, or both.',
            'form.text.required_without' => 'Write an HTML body, a text version, or both.',
        ], [
            'form.from' => 'From', 'form.subject' => 'subject', 'form.html' => 'HTML body',
            'form.text' => 'text version', 'form.template_id' => 'template',
        ]);
    }

    private function validateDelivery(): void
    {
        $this->validate([
            'form.via' => ['nullable', Rule::in(array_keys(SendVia::options()))],
            'form.per_minute' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'form.schedule_mode' => ['required', Rule::in(['now', 'later'])],
            'form.scheduled_at' => ['nullable', 'required_if:form.schedule_mode,later', 'string'],
        ], [
            'form.scheduled_at.required_if' => 'Enter a date and time, or choose "Send now".',
        ], ['form.via' => 'route or provider', 'form.per_minute' => 'limit per minute', 'form.scheduled_at' => 'schedule']);

        if ($this->form['schedule_mode'] === 'later' && $this->scheduledAt() === null) {
            $this->addError('form.scheduled_at', 'That date was not recognized. Use a format like 2026-12-01 09:00.');
        }
    }

    private function scheduledAt(): ?CarbonImmutable
    {
        if ($this->form['schedule_mode'] !== 'later' || trim((string) $this->form['scheduled_at']) === '') {
            return null;
        }

        try {
            $at = Clock::read((string) $this->form['scheduled_at']);
        } catch (Throwable) {
            return null;
        }

        return $at->isFuture() ? $at : null;
    }
}
