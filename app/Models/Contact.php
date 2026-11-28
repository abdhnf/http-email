<?php

namespace App\Models;

use App\Broadcasts\ContactFields;
use App\Support\Address;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Contact extends Model
{
    public const STATUSES = ['subscribed', 'unsubscribed', 'bounced'];

    protected $attributes = [
        'status' => 'subscribed',
        'source' => 'manual',
    ];

    protected $fillable = [
        'email', 'name', 'status', 'custom', 'token', 'source', 'subscribed_at', 'unsubscribed_at',
    ];

    protected function casts(): array
    {
        return [
            'custom' => 'array',
            'subscribed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A new or edited custom field must appear in the editors right away.
        static::saved(fn () => ContactFields::forget());
        static::deleted(fn () => ContactFields::forget());

        static::creating(function (Contact $contact) {
            $contact->token ??= Str::random(40);
            if ($contact->status === 'subscribed') {
                $contact->subscribed_at ??= now();
            }
        });
    }

    /** Stored lowercased so the unique index and upserts agree. */
    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = self::normalizeEmail((string) $value);
    }

    public static function normalizeEmail(string $value): string
    {
        $bare = Address::emailOnly($value);

        return $bare !== '' ? $bare : strtolower(trim($value));
    }

    /** One slug rule for custom field names, shared by the contact form and the importer. */
    public static function customKey(string $key): string
    {
        $key = strtolower(trim($key));
        $key = str_replace(['*', '(', ')', '/', '\\'], '', $key);
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? $key;

        return trim($key, '_');
    }

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(ContactList::class, 'contact_list_contact')->withPivot('added_at');
    }

    public function scopeSubscribed(Builder $query): Builder
    {
        return $query->where('status', 'subscribed');
    }

    public function isSubscribed(): bool
    {
        return $this->status === 'subscribed';
    }

    /** Name for greetings and previews; falls back to the local part of the address. */
    public function displayName(): string
    {
        return trim((string) $this->name) !== '' ? $this->name : Address::localPart($this->email);
    }

    public function unsubscribe(): void
    {
        if ($this->status === 'unsubscribed') {
            return;
        }

        $this->forceFill([
            'status' => 'unsubscribed',
            'unsubscribed_at' => now(),
        ])->save();
    }

    public function resubscribe(): void
    {
        $this->forceFill([
            'status' => 'subscribed',
            'subscribed_at' => $this->subscribed_at ?? now(),
            'unsubscribed_at' => null,
        ])->save();
    }

    /** Values available to a template: base fields plus the free-form custom map. */
    public function templateVariables(): array
    {
        return array_merge($this->custom ?? [], [
            'email' => $this->email,
            'name' => $this->displayName(),
        ]);
    }
}
