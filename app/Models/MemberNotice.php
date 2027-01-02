<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tells one user that the members of their mailbox changed. Whoever manages mailboxes can add themself to any of
 * them, and this is what keeps that from going unnoticed. It stays until the user dismisses it.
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

    public function sentence(): string
    {
        return match (true) {
            $this->kind === 'removed' => "{$this->actor} removed you from {$this->mailbox}.",
            $this->by_self => "{$this->actor} added themself to {$this->mailbox} and can read its mail.",
            default => "{$this->actor} added {$this->person} to {$this->mailbox}, who can now read its mail.",
        };
    }
}
