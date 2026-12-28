<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A Cloudflare Worker with its own secret and domains, for example in another Cloudflare account. */
class InboundWorker extends Model
{
    /** One writer at a time decides who owns a domain. Any number that nothing else locks. */
    private const DOMAIN_LOCK = 1187301;

    protected $fillable = ['name', 'domains', 'is_active'];

    protected $hidden = ['secret', 'previous_secret'];

    protected $attributes = ['domains' => '[]', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'previous_secret' => 'encrypted',
            'domains' => 'array',
            'is_active' => 'boolean',
            'secret_used_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'report' => 'array',
            'alert_state' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $worker) {
            $worker->public_id ??= 'wk_'.Str::random(16);
        });
    }

    public function emails(): HasMany
    {
        return $this->hasMany(InboundEmail::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Null for anything that is not the ID of an active Worker, including bytes PostgreSQL would choke on. */
    public static function findActive(string $publicId): ?self
    {
        return preg_match('/\Awk_[A-Za-z0-9]{16}\z/', $publicId) === 1
            ? self::active()->where('public_id', $publicId)->first()
            : null;
    }

    /**
     * The current secret and the one before it. Empty when APP_KEY changed and they cannot be read.
     *
     * @return array{current?: string, previous?: string}
     */
    public function secrets(): array
    {
        return array_filter([
            'current' => (string) rescue(fn () => $this->secret, '', false),
            'previous' => (string) rescue(fn () => $this->previous_secret, '', false),
        ], fn (string $secret) => $secret !== '');
    }

    /** Sets a new secret and returns it; it is not shown again. The one the Worker has now keeps working. */
    public function renewSecret(): string
    {
        $secrets = $this->secrets();
        // Nothing has arrived with the current secret yet, so the Worker still has the one before it.
        $inUse = $this->secret_used_at ? ($secrets['current'] ?? null) : ($secrets['previous'] ?? null);

        // Eloquent decrypts the old values to see what changed, which fails for unreadable ones.
        $this->setRawAttributes(['secret' => null, 'previous_secret' => null] + $this->getAttributes(), sync: $this->exists);
        $this->secret = bin2hex(random_bytes(32));
        $this->previous_secret = $inUse;
        $this->secret_used_at = null;

        return $this->secret;
    }

    /**
     * Saves, unless another active Worker has one of the domains: then nothing is saved and that Worker is returned.
     */
    public function saveUnlessTaken(): ?self
    {
        return DB::transaction(function () {
            DB::select('select pg_advisory_xact_lock(?)', [self::DOMAIN_LOCK]);

            $owner = $this->is_active
                ? self::active()->whereKeyNot($this->getKey() ?? 0)->get()->first(fn (self $w) => array_intersect($w->domains, $this->domains) !== [])
                : null;
            if (! $owner) {
                $this->save();
            }

            return $owner;
        });
    }
}
