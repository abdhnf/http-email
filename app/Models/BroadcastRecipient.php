<?php

namespace App\Models;

use App\Support\Address;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BroadcastRecipient extends Model
{
    public const STATUSES = ['pending', 'queued', 'sent', 'failed', 'skipped', 'canceled'];

    /** Statuses that still need work from the dispatcher. */
    public const OPEN = ['pending', 'queued'];

    protected $fillable = [
        'broadcast_id', 'contact_id', 'channel', 'address', 'name', 'data', 'token',
        'status', 'email_id', 'error', 'queued_at', 'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'queued_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    public function displayName(): string
    {
        return trim((string) $this->name) !== '' ? $this->name : Address::localPart($this->address);
    }

    public function unsubscribeUrl(): string
    {
        // A contact deleted after launch still gets a link; it just resolves to nothing.
        return route('unsubscribe.show', ['token' => $this->token ?: 'unknown']);
    }
}
