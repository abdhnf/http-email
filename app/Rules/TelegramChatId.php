<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TelegramChatId implements ValidationRule
{
    /** @param string $botId the bot that will send there */
    public function __construct(private readonly string $botId) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $chat = trim((string) $value);

        if (! preg_match('/\A(-?\d+|@\w+)\z/', $chat)) {
            $fail('A chat ID is a number (groups start with -) or @channelname.');
        } elseif ($chat === $this->botId) {
            $fail('This is the ID of the bot itself, and Telegram never delivers there. Enter the ID of the group or person.');
        }
    }
}
