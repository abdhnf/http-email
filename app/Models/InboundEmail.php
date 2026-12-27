<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class InboundEmail extends Model
{
    /** Days a conversation stays in the trash before inbound:prune deletes it. */
    public const TRASH_DAYS = 30;

    /** Received but not parsed after this long: the queue was down or a worker was killed. */
    public const STUCK_MINUTES = 30;

    /** The PostgreSQL spelling of the pattern in failedDmarc(). */
    public const DMARC_FAILED_SQL = '\ydmarc\s*=\s*fail\y';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['status' => 'received', 'is_read' => false, 'is_starred' => false];

    protected function casts(): array
    {
        return [
            'references' => 'array',
            'to' => 'array',
            'cc' => 'array',
            'reply_to' => 'array',
            'is_read' => 'boolean',
            'is_starred' => 'boolean',
            'is_automated' => 'boolean',
            'archived_at' => 'datetime',
            'trashed_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(MailThread::class, 'thread_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(InboundAttachment::class)->orderBy('id');
    }

    public function scopeAccessibleBy(Builder $query, User $user): void
    {
        $query->whereHas('mailbox', fn ($q) => $q->accessibleBy($user));
    }

    public function scopeStuck(Builder $query): void
    {
        $query->where('status', 'received')->where('created_at', '<', now()->subMinutes(self::STUCK_MINUTES));
    }

    /** The same mail as failedDmarc(), in a query. */
    public function scopeFailedDmarc(Builder $query): void
    {
        $query->where('auth_results', '~*', self::DMARC_FAILED_SQL);
    }

    public function attachmentDirectory(): string
    {
        return "inbound-attachments/{$this->id}";
    }

    /** "Name", or the address when the sender gave no name. */
    public function senderLabel(): string
    {
        return $this->from_name ?: ($this->from_email ?: ($this->envelope_from ?: 'Unknown sender'));
    }

    /** The receiving server's DMARC check failed: the visible From is probably not who sent this. */
    public function failedDmarc(): bool
    {
        return preg_match('/\bdmarc\s*=\s*fail\b/i', (string) $this->auth_results) === 1;
    }

    /** Remove the email with its .eml and attachments. */
    public function purge(): void
    {
        $this->delete();
        Storage::disk('local')->delete($this->raw_path);
        Storage::disk('local')->deleteDirectory($this->attachmentDirectory());
    }
}
