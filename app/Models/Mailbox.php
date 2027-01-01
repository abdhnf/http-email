<?php

namespace App\Models;

use App\Support\Address;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\Mime\Address as MimeAddress;

class Mailbox extends Model
{
    protected $fillable = ['address', 'display_name', 'is_active', 'telegram_chat_id', 'telegram_topic_id', 'telegram_content'];

    protected $attributes = ['is_active' => true, 'telegram_content' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'telegram_topic_id' => 'integer', 'telegram_content' => 'boolean'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('can_reply');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(MailThread::class);
    }

    public function inboundEmails(): HasMany
    {
        return $this->hasMany(InboundEmail::class);
    }

    /**
     * The only way to reach mail: membership. The owner role passes every permission check,
     * so permissions alone must never open a mailbox.
     */
    public function scopeAccessibleBy(Builder $query, User $user): void
    {
        $query->whereHas('members', fn ($q) => $q->whereKey($user->id));
    }

    /** Mailboxes the user may write new emails from. An inactive one would not receive the answer. */
    public function scopeWritableBy(Builder $query, User $user): void
    {
        $query->where('is_active', true)->whereHas('members', fn ($q) => $q->whereKey($user->id)->where('mailbox_user.can_reply', true));
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    public function canReply(User $user): bool
    {
        return $this->members()->whereKey($user->id)->wherePivot('can_reply', true)->exists();
    }

    /** The active mailbox for an envelope recipient. The whole address has to match, never just the local part. */
    public static function forRecipient(string $address): ?self
    {
        $normalized = Address::mailbox($address);

        return $normalized === '' ? null : self::where('address', $normalized)->where('is_active', true)->first();
    }

    /** "Name <address>" used as the From of replies. */
    public function sender(): string
    {
        return (new MimeAddress($this->address, (string) $this->display_name))->toString();
    }

    public function domain(): string
    {
        return Address::domainOf($this->address);
    }
}
