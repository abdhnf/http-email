<?php

namespace Tests\Support;

use App\Inbound\Telegram;
use App\MiniApp\AccountLinks;
use App\Models\Setting;
use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** Plays the part of Telegram: signs who opens the Mini App, with a key made for the test. */
trait OpensMiniApp
{
    use UsesDevices;

    protected string $botToken = '4242:test-token';

    private string $telegramKey;

    protected function setUpOpensMiniApp(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->telegramKey = sodium_crypto_sign_secretkey($pair);
        config(['mailroute.telegram_public_key' => bin2hex(sodium_crypto_sign_publickey($pair)), 'app.url' => 'http://localhost']);

        $this->useBot($this->botToken, 'lumen_bot');
        Setting::put('mini_app_enabled', true);
    }

    protected function useBot(string $token, string $username): void
    {
        Telegram::storeToken($token);
        Setting::put('mini_app_bot', ['id' => strstr($token, ':', true), 'username' => $username, 'main' => true]);
    }

    /** @param array<string, string> $fields replaces or adds signed fields */
    protected function initData(int $telegramId = 777, array $fields = [], string $botId = '4242'): string
    {
        $fields += [
            'auth_date' => (string) now()->timestamp,
            'query_id' => bin2hex(random_bytes(8)),
            'user' => json_encode(['id' => $telegramId, 'first_name' => 'Nadia', 'last_name' => 'P & Q', 'username' => 'nadia_contoh']),
        ];
        ksort($fields);
        $signed = "{$botId}:WebAppData\n".implode("\n", array_map(fn ($k, $v) => "{$k}={$v}", array_keys($fields), $fields));
        $signature = rtrim(strtr(base64_encode(sodium_crypto_sign_detached($signed, $this->telegramKey)), '+/', '-_'), '=');

        return http_build_query($fields + ['signature' => $signature, 'hash' => 'not-checked'], '', '&', PHP_QUERY_RFC3986);
    }

    protected function connected(User $user, int $telegramId = 777): TelegramAccount
    {
        return TelegramAccount::create(['user_id' => $user->id, 'telegram_user_id' => $telegramId, 'bot_id' => '4242', 'name' => 'Nadia', 'username' => null]);
    }

    protected function linkFor(User $user): string
    {
        return app(AccountLinks::class)->start($user);
    }

    protected function newPhone(): array
    {
        return ['session' => [], 'cookies' => []];
    }

    /** Opens the Mini App the way a phone does, through the real endpoints. */
    protected function launch(array &$phone, string $initData, ?string $deviceToken = null): TestResponse
    {
        return $this->callAction($phone, '/miniapp', [], 'arrive', [$initData, $deviceToken]);
    }

    /** What the action gave back to mini.js. */
    protected function answer(TestResponse $response): mixed
    {
        return $response->assertOk()->json('components.0.effects.returns.0');
    }

    protected function assertScreen(string $screen, TestResponse $response): void
    {
        $this->assertNull($this->answer($response));
        $this->assertSame($screen, json_decode($response->json('components.0.snapshot'), true)['data']['screen']);
    }

    protected function assertOpened(TestResponse $response): void
    {
        $this->assertSame(route('mini.inbox'), $this->answer($response)['go'] ?? null);
    }
}
