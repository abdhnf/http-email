<?php

namespace App\Models;

use App\Support\Address;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Email extends Model
{
    use HasUuids;

    public const STATUSES = ['scheduled', 'queued', 'sending', 'sent', 'failed', 'canceled'];

    protected $fillable = [
        'api_key_id', 'from', 'to', 'cc', 'bcc', 'reply_to', 'subject', 'html', 'text',
        'headers', 'tags', 'status', 'routing_rule_id', 'provider_id', 'forced_route', 'forced_provider_id', 'broadcast_id',
        'provider_message_id', 'attempts', 'scheduled_at', 'sent_at', 'failed_reason', 'idempotency_key',
        'mailbox_id', 'thread_id', 'sent_by_user_id', 'inbox_mode',
    ];

    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'reply_to' => 'array',
            'headers' => 'array',
            'tags' => 'array',
            'forced_provider_id' => 'integer',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** The provider somebody chose for this email, instead of the routing rules. */
    public function chosenProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'forced_provider_id');
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    /** Set when the email was sent from the inbox. */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    /**
     * The send log of one user. Mail sent from the inbox is left out for everybody who is not a member of its
     * mailbox, owners too: its subject and recipients are as private as its text.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->whereNull('mailbox_id')->orWhereHas('mailbox', fn ($q) => $q->accessibleBy($user)));
    }

    /**
     * Whether a user may read the body and attachments. Mail sent from the inbox belongs to its mailbox:
     * the send log permission is not enough, not even for owners.
     */
    public function contentVisibleTo(?User $user): bool
    {
        return $user !== null
            && $user->can('view_email_content')
            && ($this->mailbox_id === null || (bool) $this->mailbox?->hasMember($user));
    }

    public function routingRule(): BelongsTo
    {
        return $this->belongsTo(RoutingRule::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }

    public function attemptLogs(): HasMany
    {
        return $this->hasMany(EmailAttempt::class)->orderBy('id');
    }

    /** "Budi +2", for lists. */
    public function recipientLabel(): string
    {
        $first = (string) ($this->to[0] ?? '');
        $more = count($this->to ?? []) + count($this->cc ?? []) - 1;

        return (Address::displayName($first) ?: Address::emailOnly($first)).($more > 0 ? " +{$more}" : '');
    }

    /** Recipient domains across to/cc/bcc, lowercased. */
    public function recipientDomains(): array
    {
        $all = array_merge($this->to ?? [], $this->cc ?? [], $this->bcc ?? []);

        return array_values(array_unique(array_map(fn ($a) => self::domainOf($a), $all)));
    }

    public function fromDomain(): string
    {
        return self::domainOf($this->from);
    }

    public static function domainOf(string $address): string
    {
        return Address::domainOf($address);
    }

    /** Resend-style last_event name. */
    public function lastEvent(): string
    {
        return match ($this->status) {
            'sent' => 'delivered',
            'failed' => 'failed',
            'canceled' => 'canceled',
            'scheduled' => 'scheduled',
            default => 'queued',
        };
    }
}
