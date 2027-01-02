<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tells one user that more people can read the mail of their mailbox. Whoever manages mailboxes can add themself to any
 * of them, or send its mail to a Telegram chat of their own, and this is what keeps that from going unnoticed. It stays
 * until the user dismisses it.
 *
 * Kinds: "added" and "removed" are about members; "chat" and "chat_text" about Telegram, with the chat ID in `person`.
 */
class MemberNotice extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'kind', 'mailbox', 'person', 'actor', 'by_self'];

    protected function casts(): array
    {
        return ['by_self' => 'boolean'];
    }

    /**
     * Those who were members before hear about everybody added. Those removed hear it as well: otherwise somebody could
     * empty a mailbox first and then add themself with nobody left to tell.
     *
     * @param  list<int>  $before  user IDs of the members until now
     * @param  list<int>  $added
     * @param  list<int>  $removed
     */
    public static function membersChanged(Mailbox $mailbox, array $before, array $added, array $removed, User $actor): void
    {
        $names = User::whereIn('id', $added)->orderBy('name')->pluck('name', 'id');

        foreach (array_diff($before, [$actor->id]) as $recipient) {
            $notice = ['user_id' => $recipient, 'mailbox' => $mailbox->address, 'actor' => $actor->name];

            if (in_array($recipient, $removed, true)) {
                self::create($notice + ['kind' => 'removed', 'person' => '']);
            }
            foreach ($names as $id => $name) {
                self::create($notice + ['kind' => 'added', 'person' => $name, 'by_self' => $id === $actor->id]);
            }
        }
    }

    /**
     * Call after saving the mailbox and before changing its members. Another topic is the same group, and less than
     * before needs no notice.
     */
    public static function telegramChanged(Mailbox $mailbox, User $actor): void
    {
        $shared = $mailbox->telegram_chat_id !== null
            && ($mailbox->wasChanged('telegram_chat_id') || ($mailbox->wasChanged('telegram_content') && $mailbox->telegram_content));
        if (! $shared) {
            return;
        }

        foreach ($mailbox->members()->whereKeyNot($actor->id)->pluck('users.id') as $recipient) {
            self::create([
                'user_id' => $recipient, 'kind' => $mailbox->telegram_content ? 'chat_text' : 'chat',
                'mailbox' => $mailbox->address, 'person' => $mailbox->telegram_chat_id, 'actor' => $actor->name,
            ]);
        }
    }

    public function sentence(): string
    {
        return match (true) {
            $this->kind === 'removed' => "{$this->actor} removed you from {$this->mailbox}.",
            $this->kind === 'chat_text' => "{$this->actor} set up Telegram for {$this->mailbox}: new mail goes to chat {$this->person}, with its text.",
            $this->kind === 'chat' => "{$this->actor} set up Telegram for {$this->mailbox}: the sender and subject of new mail go to chat {$this->person}.",
            $this->by_self => "{$this->actor} added themself to {$this->mailbox} and can read its mail.",
            default => "{$this->actor} added {$this->person} to {$this->mailbox}, who can now read its mail.",
        };
    }
}
