<?php

namespace App\Livewire;

use App\Inbound\Telegram;
use App\Inbound\WorkerRegistry;
use App\Models\Email;
use App\Models\Mailbox;
use App\Models\User;
use App\Rules\TelegramChatId;
use App\Support\Address;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Mailboxes')]
class Mailboxes extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $address = '';

    public string $display_name = '';

    public string $telegram_chat_id = '';

    /** Empty is General. A topic ID only means something in the group it comes from. */
    public string $telegram_topic_id = '';

    /** The text of each email goes along, not only who wrote and about what. */
    public bool $telegram_content = true;

    /** The chat and topic as last seen together, to notice a topic left over from another chat. @var array{0: string, 1: string} */
    #[Locked]
    public array $topicSeen = ['', ''];

    /** Outcome of the last test message or new topic. @var array{ok: bool, text: string}|null */
    #[Locked]
    public ?array $telegramResult = null;

    public bool $is_active = true;

    /** Access per user id: none | read | reply. @var array<int, string> */
    public array $access = [];

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_mailboxes');
    }

    public function create(): void
    {
        $this->reset('editingId', 'address', 'display_name', 'telegram_chat_id', 'telegram_topic_id', 'telegram_content', 'topicSeen', 'telegramResult', 'is_active', 'access');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $mailbox = Mailbox::with('members')->findOrFail($id);
        $this->editingId = $mailbox->id;
        $this->address = $mailbox->address;
        $this->display_name = (string) $mailbox->display_name;
        $this->telegram_chat_id = (string) $mailbox->telegram_chat_id;
        $this->telegram_topic_id = (string) $mailbox->telegram_topic_id;
        $this->telegram_content = $mailbox->telegram_content;
        $this->topicSeen = [$this->telegram_chat_id, $this->telegram_topic_id];
        $this->telegramResult = null;
        $this->is_active = $mailbox->is_active;
        $this->access = $mailbox->members->mapWithKeys(fn (User $u) => [$u->id => $u->pivot->can_reply ? 'reply' : 'read'])->all();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        $mailbox = $this->editingId ? Mailbox::findOrFail($this->editingId) : new Mailbox;
        // The address is fixed once mail has been received for it.
        $this->address = $mailbox->exists ? $mailbox->address : strtolower(trim($this->address));

        $this->dropTopicOfAnotherChat();

        $this->validate([
            'address' => $this->addressRules(),
            'display_name' => ['nullable', 'string', 'max:80', 'regex:/\A[^\r\n<>]*\z/'],
            'is_active' => ['boolean'],
            'telegram_content' => ['boolean'],
            'access.*' => [Rule::in(['none', 'read', 'reply'])],
        ] + $this->telegramRules());

        $members = collect($this->access)->filter(fn ($level) => $level !== 'none');
        $known = User::whereIn('id', $members->keys())->pluck('id');

        DB::transaction(function () use ($mailbox, $members, $known) {
            $mailbox->fill([
                'address' => $this->address,
                'display_name' => trim($this->display_name) ?: null,
                'telegram_chat_id' => trim($this->telegram_chat_id) ?: null,
                'telegram_topic_id' => $this->topicId(),
                'telegram_content' => $this->telegram_content,
                'is_active' => $this->is_active,
            ])->save();
            $mailbox->members()->sync($members->only($known)->map(fn ($level) => ['can_reply' => $level === 'reply'])->all());
        });

        $this->showForm = false;
        $this->dispatch('toast', message: $this->editingId ? 'Mailbox updated' : 'Mailbox added');
    }

    public function updatedTelegramChatId(): void
    {
        $this->telegramResult = null;
        $this->dropTopicOfAnotherChat();
    }

    public function updatedTelegramTopicId(): void
    {
        $this->telegramResult = null;
    }

    /** Sends a line without any mail in it to the chat and topic in the form, saved or not. */
    public function testTelegram(Telegram $telegram): void
    {
        if (! $this->readyForTelegram($telegram)) {
            return;
        }

        $name = $this->editingId ? Mailbox::findOrFail($this->editingId)->address : 'a new mailbox';
        $reply = $telegram->message(trim($this->telegram_chat_id), "<b>Test message</b>\nNew mail for ".e($name).' is announced here.', $this->topicId());
        $this->telegramResult = ['ok' => $reply->ok, 'text' => $reply->ok ? 'Test message sent. Check the chat in Telegram.' : $reply->problem()];
    }

    /** Creates a topic named after the address. An existing mailbox keeps it at once, so closing the form does not lose it. */
    public function createTopic(Telegram $telegram): void
    {
        $mailbox = $this->editingId ? Mailbox::findOrFail($this->editingId) : null;
        $this->address = $mailbox ? $mailbox->address : strtolower(trim($this->address));

        if (! $this->readyForTelegram($telegram, ['address' => $this->addressRules()])) {
            return;
        }
        if ($this->topicId() !== null) {
            $this->telegramResult = ['ok' => false, 'text' => 'This mailbox already has a topic. Clear the topic ID to create another one.'];

            return;
        }

        $chat = trim($this->telegram_chat_id);
        $reply = $telegram->createTopic($chat, $this->address);
        $topic = (int) ($reply->result['message_thread_id'] ?? 0);

        if (! $reply->ok || $topic < 1) {
            $this->telegramResult = ['ok' => false, 'text' => match (true) {
                $reply->status === null => 'Telegram did not answer. Look in the group before trying again: the topic may be there already.',
                $reply->ok => 'Telegram did not return a topic ID.',
                default => $reply->problem(),
            }];

            return;
        }

        $this->telegram_topic_id = (string) $topic;
        $this->topicSeen = [$chat, $this->telegram_topic_id];
        $mailbox?->update(['telegram_chat_id' => $chat, 'telegram_topic_id' => $topic]);
        $this->telegramResult = ['ok' => true, 'text' => $mailbox
            ? "Topic {$this->address} created and saved."
            : "Topic {$this->address} created. Add the mailbox to keep it."];
    }

    /** @param array<string, mixed> $rules more fields the action depends on */
    private function readyForTelegram(Telegram $telegram, array $rules = []): bool
    {
        $this->telegramResult = null;
        $this->dropTopicOfAnotherChat();

        $telegramRules = $this->telegramRules();
        $telegramRules['telegram_chat_id'][0] = 'required';
        $this->validate($rules + $telegramRules);

        if (! $telegram->configured()) {
            $this->telegramResult = ['ok' => false, 'text' => 'There is no bot token yet. Add it under Settings, Inbox.'];
        }

        return $telegram->configured();
    }

    private function dropTopicOfAnotherChat(): void
    {
        [$chat, $topic] = $this->topicSeen;

        // A topic typed together with the new chat is kept.
        if (trim($this->telegram_chat_id) !== $chat && trim($this->telegram_topic_id) === $topic) {
            $this->telegram_topic_id = '';
        }
        $this->topicSeen = [trim($this->telegram_chat_id), trim($this->telegram_topic_id)];
    }

    private function topicId(): ?int
    {
        return trim($this->telegram_topic_id) === '' ? null : (int) $this->telegram_topic_id;
    }

    /** @return list<mixed> */
    private function addressRules(): array
    {
        return ['required', 'string', 'max:150', Rule::unique('mailboxes', 'address')->ignore($this->editingId), function ($attribute, $value, $fail) {
            if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $fail('Enter a full address, such as info@example.com.');
            } elseif (Address::mailbox($value) !== $value) {
                $fail('Leave out the +tag. Mail to info+anything@… arrives in info@… by itself.');
            }
        }];
    }

    /** @return array<string, list<mixed>> */
    private function telegramRules(): array
    {
        return [
            'telegram_chat_id' => ['nullable', 'required_with:telegram_topic_id', 'string', 'max:64', new TelegramChatId(app(Telegram::class)->botId())],
            // Telegram refuses 1, the General topic, as a destination.
            'telegram_topic_id' => ['nullable', 'integer', 'min:2', 'max:'.(2 ** 31 - 1)],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'address.unique' => 'This mailbox already exists.',
            'display_name.regex' => 'The name cannot contain < or >.',
            'telegram_chat_id.required' => 'Enter the chat ID first.',
            'telegram_chat_id.required_with' => 'A topic needs the chat ID of its group.',
            'telegram_topic_id.integer' => 'A topic ID is a whole number.',
            'telegram_topic_id.min' => 'A topic ID is 2 or higher. Leave it empty for General.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['telegram_chat_id' => 'chat ID', 'telegram_topic_id' => 'topic ID', 'display_name' => 'display name'];
    }

    public function delete(int $id): void
    {
        $mailbox = Mailbox::findOrFail($id);
        if ($mailbox->inboundEmails()->exists() || Email::where('mailbox_id', $mailbox->id)->exists()) {
            $this->dispatch('toast', type: 'error', message: 'This mailbox still holds mail. Deactivate it instead.');

            return;
        }

        $mailbox->threads()->delete();
        $mailbox->delete();
        $this->dispatch('toast', message: 'Mailbox removed');
    }

    public function render(WorkerRegistry $workers)
    {
        $domains = Mailbox::with('members')->withCount('inboundEmails')->orderBy('address')->get()
            ->groupBy(fn (Mailbox $m) => $m->domain())->sortKeys();

        return view('livewire.mailboxes', [
            'domains' => $domains,
            // Per domain, the Worker that receives its mail.
            'servedBy' => $domains->map(fn ($mailboxes, string $domain) => $workers->for($domain)),
            'users' => $this->showForm ? User::with('role')->where('is_active', true)->orderBy('name')->get() : collect(),
            'hasBot' => app(Telegram::class)->configured(),
            'receiving' => $workers->active()->isNotEmpty(),
        ]);
    }
}
