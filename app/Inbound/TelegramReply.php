<?php

namespace App\Inbound;

/** What Telegram answered to one request. */
final readonly class TelegramReply
{
    /** @param array<string, mixed> $result */
    public function __construct(
        public bool $ok,
        public ?int $status = null,
        public string $description = '',
        public array $result = [],
        public ?string $movedTo = null,
    ) {}

    public function topicMissing(): bool
    {
        return ! $this->ok && $this->says('message thread not found');
    }

    /** Telegram took the chat and topic, but not what the message says. */
    public function contentRefused(): bool
    {
        return $this->status === 400 && $this->movedTo === null && ! $this->topicMissing() && ! $this->says('chat not found');
    }

    /** The refusal in words that say what to change. */
    public function problem(): string
    {
        return match (true) {
            $this->status === null => 'Telegram could not be reached. Try again in a moment.',
            $this->movedTo !== null => "This group became a supergroup and has a new ID: {$this->movedTo}. Use that as the chat ID.",
            $this->status === 401, $this->status === 404 => 'Telegram does not know this bot token. Check it under Settings, Inbox.',
            $this->status === 429 => 'Too many messages to Telegram at the moment. Try again in a minute.',
            $this->topicMissing() => 'This topic does not exist in the group. Until that is fixed, notifications go to General.',
            $this->says('chat not found') => 'Telegram cannot find this chat. Check the chat ID (group IDs start with a minus sign) and add the bot to the group.',
            $this->says('not a forum') => 'Topics are off in this group. Turn them on in the group settings, then check the chat ID: it can change when you do.',
            $this->says('not enough rights to create a topic') => 'The bot may not create topics. Make it an admin of the group with the right to manage topics.',
            $this->says('bot was kicked') => 'The bot was removed from this group. Add it again.',
            $this->says('bot was blocked') => 'This person has blocked the bot.',
            default => 'Telegram refused: '.($this->description !== '' ? $this->description : "HTTP {$this->status}"),
        };
    }

    private function says(string $text): bool
    {
        return str_contains(strtolower($this->description), $text);
    }
}
