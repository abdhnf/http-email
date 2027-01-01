<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The Telegram account a user opens the Mini App with. */
class TelegramAccount extends Model
{
    protected $fillable = ['user_id', 'telegram_user_id', 'bot_id', 'name', 'username', 'last_used_at'];

    protected function casts(): array
    {
        return ['telegram_user_id' => 'integer', 'last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** For people to recognise; names and usernames can change hands, so nothing is ever looked up by them. */
    public function label(): string
    {
        return $this->username ? "{$this->name} (@{$this->username})" : $this->name;
    }
}
