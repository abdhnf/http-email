<?php

namespace App\Inbound;

use App\Models\Setting;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The bot token is stored encrypted and is part of the request URL, so exceptions are never logged as they are. */
class Telegram
{
    /** @param string|null $token a token that is not saved yet; null uses the saved one */
    public function __construct(private readonly ?string $token = null) {}

    public function configured(): bool
    {
        return $this->token() !== '';
    }

    public static function storeToken(?string $token): void
    {
        Setting::put('telegram_bot_token', $token === null || $token === '' ? null : Crypt::encryptString($token));
    }

    /** The bot's own user ID, which is the public part of the token. */
    public function botId(): string
    {
        return strstr($this->token(), ':', true) ?: '';
    }

    /** The bot itself: its username, and has_main_web_app. */
    public function me(): TelegramReply
    {
        return $this->request('getMe', []);
    }

    /** Without a topic, or when the topic is gone, the message lands in General. */
    public function send(string $chatId, string $html, ?int $topicId = null): TelegramReply
    {
        return $this->orGeneral($chatId, $topicId, fn (?int $topic) => $this->message($chatId, $html, $topic));
    }

    /** A message with headings, lists and tables, up to 32768 characters. Goes to General like send(). */
    public function sendRich(string $chatId, string $html, ?int $topicId = null): TelegramReply
    {
        return $this->orGeneral($chatId, $topicId, fn (?int $topic) => $this->request('sendRichMessage', [
            'chat_id' => $chatId,
            // Without detection, a stranger's email cannot mention people in the group by their @name.
            'rich_message' => ['html' => $html, 'skip_entity_detection' => true],
        ] + self::topic($topic)));
    }

    /** One attempt at exactly this place, for whoever wants to see the answer. */
    public function message(string $chatId, string $html, ?int $topicId = null): TelegramReply
    {
        return $this->request('sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ] + self::topic($topicId));
    }

    /** @param Closure(?int): TelegramReply $send */
    private function orGeneral(string $chatId, ?int $topicId, Closure $send): TelegramReply
    {
        $reply = $send($topicId);

        if ($topicId !== null && $reply->topicMissing()) {
            Log::warning('Telegram topic not found, sending to General instead', ['chat' => $chatId, 'topic' => $topicId]);
            $reply = $send(null);
        }

        return $reply;
    }

    /** @return array<string, int> */
    private static function topic(?int $id): array
    {
        return $id === null ? [] : ['message_thread_id' => $id];
    }

    /** The new topic's ID is in result['message_thread_id']. */
    public function createTopic(string $chatId, string $name): TelegramReply
    {
        return $this->request('createForumTopic', ['chat_id' => $chatId, 'name' => mb_substr($name, 0, 128)]);
    }

    /** @param array<string, mixed> $data */
    private function request(string $method, array $data): TelegramReply
    {
        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$this->token()}/{$method}", $data);
        } catch (Throwable $e) {
            Log::warning('Telegram could not be reached', ['exception' => $e::class]);

            return new TelegramReply(false);
        }

        $description = str_replace($this->token(), '[token]', (string) $response->json('description'));
        if ($response->failed()) {
            Log::warning('Telegram refused a request', ['method' => $method, 'status' => $response->status(), 'description' => $description]);
        }

        $movedTo = $response->json('parameters.migrate_to_chat_id');
        $result = $response->json('result');

        return new TelegramReply(
            $response->successful(),
            $response->status(),
            $description,
            is_array($result) ? $result : [],
            $movedTo === null ? null : (string) $movedTo,
        );
    }

    private function token(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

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
