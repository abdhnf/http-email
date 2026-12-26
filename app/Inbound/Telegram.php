<?php

namespace App\Inbound;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The bot token is stored encrypted and is part of the request URL, so exceptions are never logged as they are. */
class Telegram
{
    public function configured(): bool
    {
        return $this->token() !== '';
    }

    public static function storeToken(?string $token): void
    {
        Setting::put('telegram_bot_token', $token === null || $token === '' ? null : Crypt::encryptString($token));
    }

    public function send(string $chatId, string $html): bool
    {
        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$this->token()}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $html,
                'parse_mode' => 'HTML',
                'link_preview_options' => ['is_disabled' => true],
            ]);
        } catch (Throwable $e) {
            Log::warning('Telegram could not be reached', ['exception' => $e::class]);

            return false;
        }

        if ($response->failed()) {
            Log::warning('Telegram refused a notification', ['status' => $response->status(), 'description' => $response->json('description')]);
        }

        return $response->successful();
    }

    private function token(): string
    {
        $stored = Setting::get('telegram_bot_token');
        if (! is_string($stored) || $stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return '';
        }
    }
}
