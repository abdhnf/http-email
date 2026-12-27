<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    public const PERMISSIONS = [
        'full_access' => 'Full access',
        'email_access' => 'Email access',
        'sending_access' => 'Sending access',
    ];

    public const DESCRIPTIONS = [
        'full_access' => 'Emails, plus contacts, segments, templates and broadcasts.',
        'email_access' => 'Send emails, and read, retry and cancel the ones sent with this key.',
        'sending_access' => 'Only send emails.',
    ];

    protected $fillable = ['name', 'prefix', 'token_hash', 'permission', 'reads_all_emails', 'last_used_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'reads_all_emails' => 'boolean',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Create a key and return [model, plain token]. The plain token is never stored.
     *
     * @return array{0: self, 1: string}
     */
    public static function generate(string $name, string $permission = 'full_access', bool $readsAllEmails = false): array
    {
        $token = 're_'.Str::random(40);

        $key = self::create([
            'name' => $name,
            'prefix' => substr($token, 0, 10),
            'token_hash' => hash('sha256', $token),
            'permission' => $permission,
            'reads_all_emails' => $readsAllEmails,
        ]);

        return [$key, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
    }

    public function emails(): HasMany
    {
        return $this->hasMany(Email::class);
    }

    public function canRead(): bool
    {
        return in_array($this->permission, ['full_access', 'email_access'], true);
    }

    /**
     * The emails this key may see and change: its own, or all of them when that was chosen for the key.
     * Mail sent from the inbox is private to its mailbox and never visible to any key.
     *
     * @return Builder<Email>
     */
    public function visibleEmails(): Builder
    {
        return Email::query()->whereNull('mailbox_id')
            ->when(! $this->reads_all_emails, fn (Builder $q) => $q->where('api_key_id', $this->id));
    }

    /** Contacts, segments, templates and broadcasts. */
    public function canManageAudience(): bool
    {
        return $this->permission === 'full_access';
    }
}
