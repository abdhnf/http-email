<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role_id', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Mirrors the column default so fresh instances are active before a reload. */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function telegramAccount(): HasOne
    {
        return $this->hasOne(TelegramAccount::class);
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && $this->role !== null && $this->role->allows($permission);
    }

    public function isOwner(): bool
    {
        return (bool) $this->role?->is_owner;
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Owners can be required to use two-step verification, under Settings. */
    public function twoFactorRequired(): bool
    {
        return $this->isOwner() && Setting::get('require_owner_two_factor');
    }

    public function mustSetUpTwoFactor(): bool
    {
        return ! $this->hasTwoFactor() && $this->twoFactorRequired();
    }

    /** Nobody hands out more access than they have: only an owner grants the owner role. */
    public function canGrantRole(?Role $role): bool
    {
        if ($this->isOwner() || $role === null) {
            return true;
        }

        return ! $role->is_owner
            && array_diff($role->effectivePermissions(), $this->role?->effectivePermissions() ?? []) === [];
    }

    /** Changing an account, its password included, is as good as having its role. */
    public function canManageUser(User $user): bool
    {
        return $this->canGrantRole($user->role);
    }

    /** Not saved yet. */
    public function withoutGoogle(): static
    {
        return $this->forceFill(['google_id' => null, 'google_email' => null, 'google_photo' => null]);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return strtoupper(mb_substr($parts[0] ?? '?', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    /** Active owners other than this user — used to keep at least one owner. */
    public static function otherActiveOwners(?int $exceptId): int
    {
        return self::where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('is_owner', true))
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->count();
    }
}
