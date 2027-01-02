<?php

namespace App\Models;

use App\Broadcasts\TemplateRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Broadcast extends Model
{
    use HasUuids;

    public const STATUSES = ['draft', 'scheduled', 'running', 'paused', 'completed', 'canceled'];

    protected $fillable = [
        'name', 'status', 'channel', 'template_id', 'subject', 'html', 'text', 'contact_list_id',
        'from', 'reply_to', 'route', 'provider_id', 'tags', 'per_minute', 'window',
        'scheduled_at', 'started_at', 'finished_at', 'total', 'sent', 'failed', 'skipped', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'reply_to' => 'array',
            'tags' => 'array',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    /** Every email goes through this one, instead of a route. */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(ContactList::class, 'contact_list_id');
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function progressPercent(): int
    {
        return $this->total > 0 ? min(100, (int) round(($this->sent + $this->failed + $this->skipped) / $this->total * 100)) : 0;
    }

    /** Recipients rendered and queued, but not sent yet. */
    public function scopeWithPendingWork(Builder $query): Builder
    {
        return $query->whereIn('status', ['running']);
    }

    /** Variables a template gets for one recipient. */
    public function renderFor(BroadcastRecipient $recipient, TemplateRenderer $renderer, array $extra = []): \App\Broadcasts\RenderedEmail
    {
        $variables = array_merge($recipient->data ?? [], [
            'email' => $recipient->address,
            'name' => $recipient->name ?: \App\Support\Address::localPart($recipient->address),
            'broadcast_name' => $this->name,
            'unsubscribe_url' => $recipient->unsubscribeUrl(),
        ], $extra);

        return $renderer->render((string) $this->subject, $this->html, $this->text, $variables);
    }
}
