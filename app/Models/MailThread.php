<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailThread extends Model
{
    use HasUuids;

    public const FOLDERS = ['inbox' => 'Inbox', 'starred' => 'Starred', 'sent' => 'Sent', 'archive' => 'Archive', 'trash' => 'Trash'];

    protected $fillable = ['mailbox_id', 'subject', 'last_message_at', 'sent_only'];

    /** The id stays an internal number; addresses use the uuid, which says nothing about how much mail there is. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'sent_only' => 'boolean'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function inboundEmails(): HasMany
    {
        return $this->hasMany(InboundEmail::class, 'thread_id');
    }

    /** Everything we sent in this conversation. */
    public function sentEmails(): HasMany
    {
        return $this->hasMany(Email::class, 'thread_id');
    }

    /**
     * Put in the References of an email that starts a conversation. Mail programs copy it into the answer, also
     * when the provider replaced the Message-ID, so the answer finds its way back. See ThreadResolver.
     */
    public function reference(): string
    {
        return "{$this->uuid}.thread@{$this->mailbox->domain()}";
    }

    public function scopeAccessibleBy(Builder $query, User $user): void
    {
        $query->whereHas('mailbox', fn ($q) => $q->accessibleBy($user));
    }

    public function scopeUnread(Builder $query): void
    {
        $query->whereHas('inboundEmails', fn ($q) => $q->where('is_read', false));
    }

    /**
     * A new answer brings an archived or trashed conversation back to the inbox. Sent has every conversation
     * we wrote in, unless it is in the trash.
     */
    public function scopeInFolder(Builder $query, string $folder): void
    {
        $inbox = fn ($q) => $q->whereNull('trashed_at')->whereNull('archived_at');

        match ($folder) {
            'starred' => $query->whereHas('inboundEmails', fn ($q) => $q->whereNull('trashed_at')->where('is_starred', true)),
            'sent' => $query->whereHas('sentEmails')->where(fn ($q) => $q
                ->where('sent_only', true)->orWhereHas('inboundEmails', fn ($q) => $q->whereNull('trashed_at'))),
            'archive' => $query->whereHas('inboundEmails', fn ($q) => $q->whereNull('trashed_at')->whereNotNull('archived_at'))
                ->whereDoesntHave('inboundEmails', $inbox),
            'trash' => $query->whereHas('inboundEmails')->whereDoesntHave('inboundEmails', fn ($q) => $q->whereNull('trashed_at')),
            default => $query->whereHas('inboundEmails', $inbox),
        };
    }

    public function touchLastMessage(\DateTimeInterface $at): void
    {
        self::whereKey($this->id)->where('last_message_at', '<', $at)->update(['last_message_at' => $at]);
    }
}
