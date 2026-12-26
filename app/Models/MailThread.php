<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailThread extends Model
{
    public const FOLDERS = ['inbox' => 'Inbox', 'starred' => 'Starred', 'archive' => 'Archive', 'trash' => 'Trash'];

    protected $fillable = ['mailbox_id', 'subject', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function inboundEmails(): HasMany
    {
        return $this->hasMany(InboundEmail::class, 'thread_id');
    }

    /** Replies and forwards sent from this conversation. */
    public function sentEmails(): HasMany
    {
        return $this->hasMany(Email::class, 'thread_id');
    }

    public function scopeAccessibleBy(Builder $query, User $user): void
    {
        $query->whereHas('mailbox', fn ($q) => $q->accessibleBy($user));
    }

    /** A new answer brings an archived or trashed conversation back to the inbox. */
    public function scopeInFolder(Builder $query, string $folder): void
    {
        $inbox = fn ($q) => $q->whereNull('trashed_at')->whereNull('archived_at');

        match ($folder) {
            'starred' => $query->whereHas('inboundEmails', fn ($q) => $q->whereNull('trashed_at')->where('is_starred', true)),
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
