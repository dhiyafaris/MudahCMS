<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connects a Telegram bot without the owner having to look up a chat ID: they open their bot from a link
 * that carries a one-time code, and the chat that sends the code back is where alerts will go. Anyone can
 * message a bot, so a message without the code is never enough.
 */
final class TelegramConnect
{
    private const MINUTES = 15;

    /** No 0/O or 1/I: the code may be typed by hand on another device. */
    private const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** The token inside what was pasted: people also copy BotFather's whole message, or the "bot" from an address. */
    public static function cleanToken(string $typed): string
    {
        return preg_match('/\d{5,20}:[A-Za-z0-9_-]{30,64}/', $typed, $found) === 1 ? $found[0] : trim($typed);
    }

    public static function looksLikeToken(string $token): bool
    {
        return preg_match('/^\d+:[A-Za-z0-9_-]+$/D', $token) === 1;
    }

    /**
     * Checks the token with Telegram and starts waiting for the code. Nothing is saved yet.
     *
     * @return array{bot: string, url: string, command: string}
     *
     * @throws RuntimeException with a message for the owner
     */
    public static function begin(User $user, string $token): array
    {
        if (! self::looksLikeToken($token)) {
            throw new RuntimeException(__('cms.notifications.err_telegram_token'));
        }

        $bot = (string) (self::call($token, 'getMe')['username'] ?? '');
        if (preg_match('/^\w{3,40}$/D', $bot) !== 1) {
            throw new RuntimeException(__('cms.notifications.err_telegram_token'));
        }

        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
        }
        self::remember($user, ['token' => $token, 'code' => $code, 'since' => now()->timestamp]);

        return ['bot' => '@'.$bot, 'url' => "https://t.me/{$bot}?start={$code}", 'command' => "/start@{$bot} {$code}"];
    }

    /**
     * The chat that sent the code, or null while nobody has. Once saved, it gives what finish() kept.
     * other_message means somebody wrote to the bot since the click, but without the code.
     *
     * @return array{token: string, chat_id: string, name: string}|array{done: array<string, mixed>}|array{other_message: true}|null
     *
     * @throws RuntimeException with a message for the owner
     */
    public static function find(User $user): ?array
    {
        $waiting = json_decode((string) rescue(fn () => Crypt::decryptString((string) Cache::get(self::key($user))), '', false), true);
        if (! is_array($waiting)) {
            throw new RuntimeException(__('cms.notifications.connect_expired'));
        }
        if (isset($waiting['done'])) {
            return $waiting;
        }

        $otherMessage = false;
        // The newest 100 messages: without a start point Telegram gives the oldest ones, which could all be from others.
        foreach (self::call($waiting['token'], 'getUpdates', ['offset' => -100, 'limit' => 100]) as $update) {
            $message = $update['message'] ?? null;
            $text = is_array($message) ? ($message['text'] ?? null) : null;
            $chat = is_array($message) ? ($message['chat'] ?? null) : null;
            if (is_string($text) && is_int($chat['id'] ?? null)
                && preg_match('/^\/start(?:@\w+)?\s+(\S+)\s*$/D', $text, $sent) === 1
                && hash_equals($waiting['code'], strtoupper($sent[1]))) {
                // Two checks can find it at the same moment. One saves it, the other asks again and gets the result.
                if (! Cache::add(self::key($user).':'.$waiting['code'], 1, 30)) {
                    return null;
                }
                $name = trim((string) ($chat['title'] ?? $chat['first_name'] ?? ''));

                return ['token' => $waiting['token'], 'chat_id' => (string) $chat['id'], 'name' => $name !== '' ? $name : (string) $chat['id']];
            }
            $otherMessage = $otherMessage || (is_string($text) && (int) ($message['date'] ?? 0) >= $waiting['since']);
        }

        return $otherMessage ? ['other_message' => true] : null;
    }

    /**
     * Ends the waiting but keeps the result a while: when the answer to the page got lost, it asks again.
     *
     * @param  array<string, mixed>  $result
     */
    public static function finish(User $user, array $result): void
    {
        self::remember($user, ['done' => $result]);
    }

    /** What went wrong, in words the owner can act on; null for anything else Telegram says. */
    public static function explain(string $telegramSays): ?string
    {
        return match (true) {
            in_array($telegramSays, ['Not Found', 'Unauthorized'], true) => __('cms.notifications.err_telegram_token'),
            str_contains($telegramSays, 'webhook') => __('cms.notifications.err_telegram_in_use'),
            str_contains($telegramSays, 'chat not found'), str_contains($telegramSays, "can't initiate") => __('cms.notifications.err_telegram_start'),
            str_contains($telegramSays, 'was blocked'), str_contains($telegramSays, 'was kicked') => __('cms.notifications.err_telegram_blocked'),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<mixed>
     */
    private static function call(string $token, string $method, array $data = []): array
    {
        try {
            $response = Http::connectTimeout(4)->timeout(8)->acceptJson()->asForm()->post("https://api.telegram.org/bot{$token}/{$method}", $data);
        } catch (ConnectionException) {
            // getMe worked a moment ago, so this is a hiccup: the page asks again until the code runs out.
            if ($method === 'getUpdates') {
                return [];
            }
            throw new RuntimeException(__('cms.notifications.err_telegram_unreachable'));
        }

        $says = (string) ($response->json('description') ?: 'HTTP '.$response->status());
        $result = $response->json('result');
        if ($response->successful() && is_array($result)) {
            return $result;
        }
        // Telegram is busy, or another check of ours was still open. The next one gets the answer.
        if ($method === 'getUpdates' && ($response->status() >= 429 || ($response->status() === 409 && ! str_contains($says, 'webhook')))) {
            return [];
        }

        throw new RuntimeException(self::explain($says) ?? __('cms.notifications.test_telegram_failed', ['error' => $says]));
    }

    /** @param array<string, mixed> $data */
    private static function remember(User $user, array $data): void
    {
        Cache::put(self::key($user), Crypt::encryptString((string) json_encode($data)), now()->addMinutes(self::MINUTES));
    }

    private static function key(User $user): string
    {
        return 'telegram-connect:'.$user->id;
    }
}
