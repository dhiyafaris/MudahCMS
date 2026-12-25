<?php

namespace Tests\Feature;

use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\SettingsVersion;
use App\Support\TelegramConnect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramConnectTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '123456789:TEST-TOKEN-NOT-REAL-000000000000000';

    /** @var list<array<string, mixed>> */
    private array $updates = [];

    /** @var array<string, array{int, array<string, mixed>}> */
    private array $answers = [];

    private ?\Closure $duringSend = null;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        $this->seed();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($this->admin);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $method = basename($request->url());
            if ($method === 'sendMessage' && $this->duringSend) {
                ($this->duringSend)();
            }
            [$status, $body] = $this->answers[$method] ?? [200, ['ok' => true, 'result' => match ($method) {
                'getMe' => ['id' => 1, 'username' => 'kedai_bot'],
                'getUpdates' => $this->updates,
                default => ['message_id' => 1],
            }]];

            return Http::response($body, $status);
        });
    }

    public function test_tapping_start_connects_the_chat_and_saves_it(): void
    {
        $connect = $this->connect(self::TOKEN)->assertOk()->assertJsonPath('bot', '@kedai_bot');
        $code = $this->code($connect);
        $this->assertSame("https://t.me/kedai_bot?start={$code}", $connect->json('url'));
        $this->assertSame("/start@kedai_bot {$code}", $connect->json('command'));
        $this->assertFalse($this->config()['has_telegram_token'], 'Nothing may be saved before the chat is known.');

        $this->check()->assertOk()->assertExactJson(['connected' => false]);

        $this->updates = [$this->message(42, "/start {$code}", ['first_name' => 'Aina'])];
        $this->check(['edit_version' => SettingsVersion::current('settings')])->assertOk()
            ->assertJsonPath('connected', true)->assertJsonPath('chat_id', '42')
            ->assertJsonPath('message', __('cms.notifications.connect_done', ['name' => 'Aina']))
            ->assertJsonPath('edit_version', SettingsVersion::current('settings'));

        $config = $this->config();
        $this->assertTrue($config['telegram_enabled']);
        $this->assertSame('42', $config['telegram_chat_id']);
        $this->assertSame(self::TOKEN, NotificationService::decryptedTelegramToken());
        $this->assertSame(1, SecurityLog::where('event', 'alert_settings_changed')->count());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '42');

    }

    public function test_a_page_that_missed_the_answer_gets_it_again_and_nothing_is_sent_twice(): void
    {
        $opened = SettingsVersion::current('settings');
        $code = $this->code($this->connect(self::TOKEN));
        $this->updates = [$this->message(42, "/start {$code}")];
        $first = $this->check(['edit_version' => $opened])->assertJsonPath('connected', true)->json();
        $sent = $this->welcomes();

        $this->updates = [$this->message(66, "/start {$code}")];
        $this->check(['edit_version' => $opened])->assertOk()->assertExactJson($first);
        $this->check(['edit_version' => 'another page'])->assertJsonPath('connected', true)->assertJsonPath('edit_version', null);
        $this->assertSame([1, 1], [$sent, $this->welcomes()]);
        $this->assertSame('42', $this->config()['telegram_chat_id']);
    }

    public function test_only_one_of_two_checks_at_the_same_moment_saves(): void
    {
        $code = $this->code($this->connect(self::TOKEN));
        $this->updates = [$this->message(42, "/start {$code}")];
        $this->assertSame('42', TelegramConnect::find($this->admin)['chat_id']);
        $this->check()->assertExactJson(['connected' => false]);
        $this->assertSame(0, $this->welcomes());
    }

    public function test_a_save_by_someone_else_during_the_welcome_message_still_gives_a_warning(): void
    {
        $code = $this->code($this->connect(self::TOKEN));
        $this->updates = [$this->message(42, "/start {$code}")];
        $this->duringSend = fn () => Cms::setSetting('site_title', 'Changed by someone else', 'general');
        $version = $this->check(['edit_version' => SettingsVersion::current('settings')])->json('edit_version');
        $this->assertNotNull($version);
        $this->assertNotSame(SettingsVersion::current('settings'), $version);
    }

    public function test_the_old_chat_is_told_when_alerts_move(): void
    {
        NotificationService::saveTelegram(self::TOKEN, '42');
        $code = $this->code($this->connect(''));
        $this->updates = [$this->message(77, "/start {$code}")];
        $this->check()->assertJsonPath('connected', true);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '42' && str_contains($r['text'], '"42" -> "77"'));
    }

    public function test_a_stranger_who_messages_the_bot_is_not_connected(): void
    {
        $code = $this->code($this->connect(self::TOKEN));
        $this->updates = [
            $this->message(66, '/start'), $this->message(66, '/start WRONGCOD'), $this->message(66, $code), $this->message(66, "hi /start {$code}"),
            $this->message(66, "/start {$code} more"), ['update_id' => 1, 'message' => ['text' => "/start {$code}"]],
            ['update_id' => 1, 'message' => ['chat' => ['id' => 66], 'text' => ['x']]], ['update_id' => 1, 'message' => 'x'],
            ['update_id' => 1, 'callback_query' => ['message' => ['chat' => ['id' => 66], 'text' => "/start {$code}"]]],
        ];
        $this->check()->assertOk()->assertExactJson(['connected' => false]);
        $this->assertSame('', $this->config()['telegram_chat_id']);
    }

    public function test_a_message_without_the_code_is_mentioned_only_when_it_came_after_the_click(): void
    {
        $now = now()->startOfSecond();
        $this->travelTo($now);
        $code = $this->code($this->connect(self::TOKEN));
        $sent = function (string $text, int $seconds) use ($now): array {
            $update = $this->message(42, $text);
            $update['message']['date'] = $now->timestamp + $seconds;

            return $update;
        };

        $this->updates = [$sent('/start', -5)];
        $this->check()->assertExactJson(['connected' => false]);
        $this->updates[] = $sent('/start', 5);
        $this->check()->assertExactJson(['connected' => false, 'other_message' => true]);
        $this->assertSame('', $this->config()['telegram_chat_id']);

        $this->updates[] = $sent("/start {$code}", 20);
        $this->check()->assertJsonPath('connected', true)->assertJsonPath('chat_id', '42')->assertJsonMissingPath('other_message');
    }

    public function test_an_old_code_stops_working(): void
    {
        $old = $this->code($this->connect(self::TOKEN));
        $new = $this->code($this->connect(self::TOKEN));
        $this->updates = [$this->message(66, "/start {$old}")];
        $this->check()->assertExactJson(['connected' => false]);

        $this->travel(16)->minutes();
        $this->updates = [$this->message(42, "/start {$new}")];
        $this->check()->assertStatus(422);
        $this->assertSame('', $this->config()['telegram_chat_id']);
    }

    public function test_a_group_and_a_code_typed_in_small_letters_work(): void
    {
        $code = $this->code($this->connect(self::TOKEN));
        $this->updates = [$this->message(-1001234567890, '/start@kedai_bot '.strtolower($code), ['title' => 'Staff', 'type' => 'supergroup'])];
        $this->check()->assertJsonPath('connected', true)->assertJsonPath('chat_id', '-1001234567890');
    }

    /** @return array<string, array{string}> */
    public static function pastedTokens(): array
    {
        return [
            'spaces around it' => ['  '.self::TOKEN."\n"],
            'the whole message' => ["Use this token to access the HTTP API:\n".self::TOKEN."\nKeep your token secure"],
            'bot in front' => ['bot'.self::TOKEN],
        ];
    }

    #[DataProvider('pastedTokens')]
    public function test_a_token_pasted_untidily_works_in_both_places(string $pasted): void
    {
        $this->connect($pasted)->assertOk();
        Http::assertSent(fn ($r) => $r->url() === 'https://api.telegram.org/bot'.self::TOKEN.'/getMe');

        $this->put(route('admin.settings.update'), ['site_title' => 'X', 'active_theme' => Cms::activeTheme(), 'site_locale' => 'en', 'notifications_settings_present' => '1', 'notify_telegram_token' => $pasted])->assertSessionHasNoErrors();
        $this->assertSame(self::TOKEN, NotificationService::decryptedTelegramToken());
    }

    public function test_something_that_is_not_a_token_gets_a_clear_message(): void
    {
        foreach (['', '@kedai_bot', 'https://t.me/kedai_bot', '123456789', '123:a/../../x', "123:abc\nx"] as $wrong) {
            $this->connect($wrong)->assertStatus(422)->assertJsonPath('message', __('cms.notifications.err_telegram_token'));
        }
        Http::assertNothingSent();
        $this->put(route('admin.settings.update'), ['site_title' => 'X', 'notifications_settings_present' => '1', 'notify_telegram_token' => '@kedai_bot'])
            ->assertSessionHasErrors(['notify_telegram_token' => __('cms.notifications.err_telegram_token')]);
    }

    /** @return array<string, array{string, int, string, string}> */
    public static function telegramErrors(): array
    {
        return [
            'incomplete token' => ['getMe', 404, 'Not Found', 'err_telegram_token'],
            'replaced token' => ['getMe', 401, 'Unauthorized', 'err_telegram_token'],
            'bot used elsewhere' => ['getUpdates', 409, "Conflict: can't use getUpdates method while webhook is active", 'err_telegram_in_use'],
            'chat that never tapped Start' => ['sendMessage', 400, 'Bad Request: chat not found', 'err_telegram_start'],
            'blocked bot' => ['sendMessage', 403, 'Forbidden: bot was blocked by the user', 'err_telegram_blocked'],
        ];
    }

    #[DataProvider('telegramErrors')]
    public function test_what_telegram_says_is_put_in_plain_words(string $method, int $status, string $says, string $key): void
    {
        if ($method !== 'getMe') {
            $this->connect(self::TOKEN)->assertOk();
        }
        $this->answers[$method] = [$status, ['ok' => false, 'description' => $says]];
        if ($method === 'sendMessage') {
            NotificationService::saveTelegram(self::TOKEN, '42');
            $this->post(route('admin.settings.test-telegram'))->assertSessionHas('error', __('cms.notifications.'.$key));

            return;
        }
        ($method === 'getMe' ? $this->connect(self::TOKEN) : $this->check())->assertStatus(422)->assertJsonPath('message', __('cms.notifications.'.$key));
    }

    public function test_a_check_that_overlaps_another_one_is_asked_again(): void
    {
        $this->connect(self::TOKEN);
        $this->answers['getUpdates'] = [409, ['ok' => false, 'description' => 'Conflict: terminated by other getUpdates request']];
        $this->check()->assertOk()->assertExactJson(['connected' => false]);
    }

    public function test_a_hiccup_while_waiting_does_not_end_the_waiting(): void
    {
        $this->connect(self::TOKEN);
        foreach ([429, 502] as $status) {
            $this->answers['getUpdates'] = [$status, ['ok' => false]];
            $this->check()->assertOk()->assertExactJson(['connected' => false]);
        }
        Http::swap(new Factory);
        Http::fake(fn () => Http::failedConnection('cURL error 28'));
        $this->check()->assertOk()->assertExactJson(['connected' => false]);
    }

    public function test_telegram_that_does_not_answer_gives_a_message_without_the_token(): void
    {
        Http::swap(new Factory);
        Http::fake(fn () => Http::failedConnection('cURL error 28 for https://api.telegram.org/bot'.self::TOKEN.'/getMe'));
        $this->connect(self::TOKEN)->assertStatus(422)->assertJsonPath('message', __('cms.notifications.err_telegram_unreachable'));
    }

    public function test_connecting_again_uses_the_saved_token_and_changes_nothing_when_it_is_the_same_chat(): void
    {
        NotificationService::saveTelegram(self::TOKEN, '42');
        $code = $this->code($this->connect('')->assertOk());
        $this->updates = [$this->message(42, "/start {$code}")];
        $this->check()->assertJsonPath('connected', true);
        $this->assertSame(0, SecurityLog::where('event', 'alert_settings_changed')->count());
    }

    public function test_a_page_someone_else_saved_meanwhile_keeps_its_warning(): void
    {
        $opened = SettingsVersion::current('settings');
        $code = $this->code($this->connect(self::TOKEN));
        Cms::setSetting('site_title', 'Changed by someone else', 'general');
        $this->updates = [$this->message(42, "/start {$code}")];
        $this->check(['edit_version' => $opened])->assertJsonPath('connected', true)->assertJsonPath('edit_version', null);
    }

    public function test_only_a_super_admin_can_connect(): void
    {
        $this->actingAs(User::where('email', 'client@example.com')->firstOrFail());
        $this->connect(self::TOKEN)->assertForbidden();
        $this->check()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_each_admin_has_their_own_code(): void
    {
        $code = $this->code($this->connect(self::TOKEN));
        $this->updates = [$this->message(42, "/start {$code}")];
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]));
        $this->check()->assertStatus(422);
        $this->assertSame('', $this->config()['telegram_chat_id']);
    }

    private function connect(string $token): TestResponse
    {
        return $this->postJson(route('admin.settings.telegram.connect'), ['token' => $token]);
    }

    /** @param array<string, string> $data */
    private function check(array $data = []): TestResponse
    {
        return $this->postJson(route('admin.settings.telegram.check'), $data);
    }

    private function code(TestResponse $connect): string
    {
        return substr((string) $connect->json('command'), -8);
    }

    private function welcomes(): int
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), '/sendMessage') && str_starts_with($r['text'], 'Connected!'))->count();
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        Cms::flushMemoryCache();

        return NotificationService::configSummary();
    }

    /**
     * @param  array<string, string>  $chat
     * @return array<string, mixed>
     */
    private function message(int $id, string $text, array $chat = []): array
    {
        return ['update_id' => 1, 'message' => ['text' => $text, 'chat' => ['id' => $id] + $chat]];
    }
}
