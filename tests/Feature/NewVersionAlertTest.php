<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Cms;
use App\Support\Update\NewVersionAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NewVersionAlertTest extends TestCase
{
    use RefreshDatabase;

    /** What the fake GitHub answers: a version, an HTTP status, or something else to send as it is. */
    private mixed $github = '9.9.9';

    private bool $telegramWorks = true;

    /** @var list<string> */
    private array $messages = [];

    private int $checks = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['cms.update_alerts' => true]);
        Cms::flushMemoryCache();
        Http::fake([
            'api.github.com/*' => function () {
                $this->checks++;

                return match (true) {
                    $this->github === 'down' => throw new ConnectionException('timed out'),
                    is_int($this->github) => Http::response('no', $this->github),
                    is_string($this->github) && preg_match('/^\d+\.\d+\.\d+$/', $this->github) === 1 => Http::response(self::release($this->github)),
                    default => Http::response($this->github),
                };
            },
            'api.telegram.org/*' => function (Request $request) {
                $this->messages[] = (string) $request['text'];

                return Http::response(['ok' => $this->telegramWorks], $this->telegramWorks ? 200 : 500);
            },
        ]);
    }

    private static function release(string $version): array
    {
        $name = "mudah-cms-{$version}-upgrade.zip";

        return ['tag_name' => "v{$version}", 'assets' => [['name' => $name, 'size' => 5, 'browser_download_url' => "https://github.com/dhiyafaris/MudahCMS/releases/download/v{$version}/{$name}"]]];
    }

    private function telegramOn(): void
    {
        foreach (['notify_telegram_enabled' => '1', 'notify_telegram_chat_id' => '42', 'notify_telegram_token_enc' => Crypt::encryptString('123:abc')] as $key => $value) {
            Cms::setSetting($key, $value, 'notifications');
        }
    }

    private function visit(string $path = '/'): void
    {
        Cms::flushMemoryCache();
        $this->get($path);
    }

    private function nextDay(): void
    {
        $this->travel(25)->hours();
        // The clock used for the check is the real one, so the saved time moves back instead.
        Setting::where('key', 'update_next_check')->update(['value' => (string) (time() - 1)]);
        Cache::flush();
    }

    public function test_an_ordinary_visit_tells_the_owner_once_per_version(): void
    {
        $this->telegramOn();
        $this->visit();
        $this->visit('/blog');
        $this->assertSame(1, $this->checks, 'Checked once a day, however many visits.');
        $this->assertCount(1, $this->messages);
        $this->assertStringContainsString('9.9.9', $this->messages[0]);
        $this->assertStringContainsString((string) config('cms.version'), $this->messages[0]);
        $this->assertStringContainsString('/releases/tag/v9.9.9', $this->messages[0]);
        $this->assertStringContainsString('/admin/system#updates', $this->messages[0]);

        $this->nextDay();
        $this->visit();
        $this->assertSame(2, $this->checks);
        $this->assertCount(1, $this->messages, 'The same version is not announced again.');

        $this->github = '9.10.0';
        $this->nextDay();
        $this->visit();
        $this->assertCount(2, $this->messages);
        $this->assertStringContainsString('9.10.0', $this->messages[1]);
    }

    public function test_updating_and_undoing_the_update_does_not_repeat_the_message(): void
    {
        $this->telegramOn();
        $before = config('cms.version');
        $this->visit();
        foreach (['9.9.9', $before] as $version) {
            config(['cms.version' => $version]);
            $this->nextDay();
            $this->visit();
        }
        $this->assertSame(3, $this->checks);
        $this->assertCount(1, $this->messages);
        $this->assertSame('9.9.9', NewVersionAlert::newerVersion(), 'The notice is back after Undo.');
    }

    public function test_the_message_also_goes_by_email(): void
    {
        Mail::fake();
        Cms::setSetting('notify_email_mode', 'cpanel', 'notifications');
        Cms::setSetting('notify_email_to', 'owner@example.com', 'notifications');
        $this->visit();

        $this->assertSame([], $this->messages);
        $this->assertTrue(json_decode(Setting::where('key', 'update_alert_state')->value('value'), true)['sent']);
    }

    public function test_the_message_uses_the_sites_language(): void
    {
        $this->telegramOn();
        app()->setLocale('ms');
        $this->visit();
        $this->assertStringContainsString('Mudah CMS 9.9.9 telah dikeluarkan', $this->messages[0]);
    }

    public function test_only_super_admins_see_the_dashboard_notice_and_it_never_waits_for_github(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $notice = __('cms.update.available', ['version' => '9.9.9']);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee($notice);
        $this->assertSame(1, $this->checks, 'Asked after the page was sent.');
        Cms::flushMemoryCache();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee($notice);
        $this->actingAs($editor)->get('/admin')->assertOk()->assertDontSee($notice);

        config(['cms.version' => '9.9.9']);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee($notice);
    }

    public function test_the_switch_stops_the_check_the_message_and_the_notice(): void
    {
        $this->telegramOn();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        Cms::setSetting('update_latest_version', '9.9.9', 'technical');
        $settings = ['site_title' => 'Site', 'active_theme' => 'starter', 'site_locale' => 'en', 'notifications_settings_present' => '1',
            'notify_telegram_enabled' => '1', 'notify_telegram_chat_id' => '42'];
        // Changing the switch sends a security alert of its own, which is not what this test is about.
        $versionMessages = fn (): array => array_filter($this->messages, fn (string $m) => str_contains($m, '9.9.9'));

        $this->actingAs($admin)->put('/admin/settings', $settings)->assertSessionHasNoErrors();
        Cms::flushMemoryCache();
        $this->actingAs($admin)->get('/admin')->assertDontSee('9.9.9');
        $this->visit();
        $this->assertSame(0, $this->checks);
        $this->assertSame([], $versionMessages());

        $this->actingAs($admin)->put('/admin/settings', $settings + ['notify_on_update' => '1'])->assertSessionHasNoErrors();
        $this->visit();
        $this->assertCount(1, $versionMessages());
    }

    public static function badAnswers(): array
    {
        return ['no connection' => ['down'], 'too many requests' => [403], 'server error' => [500], 'not a release' => [['hello' => 'world']],
            'a list' => [[1, 2]], 'not JSON' => ['<html>oops</html>'], 'a strange tag' => [['tag_name' => '9.9.9<script>', 'assets' => []]]];
    }

    #[DataProvider('badAnswers')]
    public function test_a_bad_answer_from_github_is_tried_again_in_two_hours(mixed $answer): void
    {
        $this->telegramOn();
        $this->github = $answer;
        Cms::flushMemoryCache();
        $this->get('/')->assertOk();

        $this->assertSame([], $this->messages);
        $this->assertNull(NewVersionAlert::newerVersion());
        $this->assertEqualsWithDelta(time() + 7200, (int) Setting::where('key', 'update_next_check')->value('value'), 10);
    }

    public function test_a_message_that_cannot_be_sent_is_tried_three_times(): void
    {
        $this->telegramOn();
        $this->telegramWorks = false;
        for ($day = 1; $day <= 5; $day++) {
            $this->visit();
            $this->nextDay();
        }
        $this->assertCount(3, $this->messages);
    }

    public function test_alerts_set_up_later_still_announce_the_version_that_is_out(): void
    {
        $this->visit();
        $this->telegramOn();
        $this->nextDay();
        $this->visit();
        $this->assertCount(1, $this->messages);
    }

    public function test_an_old_or_damaged_setting_does_not_stop_the_check(): void
    {
        $this->telegramOn();
        Cms::setSetting('update_alert_state', 'not json', 'technical');
        foreach (['abc', (string) (time() + 400 * 86400), '-5'] as $i => $value) {
            Cache::flush();
            Cms::setSetting('update_next_check', $value, 'technical');
            $this->visit();
            $this->assertSame($i + 1, $this->checks, "Value: {$value}");
        }
        $this->assertCount(1, $this->messages);
    }

    public function test_a_check_started_by_a_server_whose_clock_is_ahead_is_not_repeated(): void
    {
        $this->telegramOn();
        Cms::setSetting('update_next_check', (string) (time() + 86400 + 30), 'technical');
        $this->visit();
        $this->assertSame(0, $this->checks);
    }

    public function test_pages_that_are_not_ordinary_views_do_not_start_the_check(): void
    {
        $this->visit('/no-such-page');
        $this->visit('/up');
        $this->assertSame(0, $this->checks);
    }

    /** Real PHP processes on one database file, which is also held busy while they all try. */
    public function test_visitors_at_the_same_moment_send_one_message(): void
    {
        $dir = storage_path('framework/testing/alert-'.uniqid());
        File::ensureDirectoryExists($dir);
        $file = $dir.'/site.sqlite';
        touch($file);
        $env = ['APP_KEY' => config('app.key'), 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file, 'DB_URL' => '',
            'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'CMS_UPDATE_ALERTS' => 'true', 'TEST_RELEASE' => json_encode(self::release('9.9.9'))] + getenv();
        $running = [];

        try {
            config(['database.connections.busy' => ['database' => $file] + config('database.connections.sqlite')]);
            $this->artisan('migrate', ['--database' => 'busy', '--force' => true])->assertSuccessful();
            app('db')->purge('busy');
            $db = new PDO('sqlite:'.$file);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $save = $db->prepare("insert into settings (key, value, \"group\") values (?, ?, 'x')");
            $rows = ['notify_telegram_enabled' => '1', 'notify_telegram_chat_id' => '42', 'notify_telegram_token_enc' => Crypt::encryptString('123:abc')];

            // First with no saved time at all, then with one that has passed.
            foreach ([$rows, null] as $round => $seed) {
                foreach ($seed ?? [] as $key => $value) {
                    $save->execute([$key, $value]);
                }
                if ($seed === null) {
                    $db->exec("update settings set value = '1' where key = 'update_next_check'");
                    $db->exec("delete from settings where key = 'update_alert_state'");
                }
                $save->closeCursor();

                for ($i = 0; $i < 5; $i++) {
                    $process = proc_open([PHP_BINARY, base_path('tests/scripts/version-check-visitor.php')], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path(), $env);
                    $running[] = $process;
                    $visitors[$round][] = $pipes;
                }
                foreach ($visitors[$round] as $pipes) {
                    $this->assertSame("ready\n", fgets($pipes[1]));
                }
                $db->exec('begin immediate');
                foreach ($visitors[$round] as $pipes) {
                    fwrite($pipes[0], "go\n");
                }
                usleep(700_000);
                $db->exec('commit');

                $output = '';
                foreach ($visitors[$round] as $pipes) {
                    $output .= stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
                }
                $this->assertSame("sent\n", $output, "Round {$round}");
            }
        } finally {
            foreach ($running as $process) {
                proc_terminate($process);
                proc_close($process);
            }
            $db = $save = null;
            File::deleteDirectory($dir);
        }
    }
}
