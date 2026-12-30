<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Backup\LockedFile;
use App\Support\Backup\OffsiteBackup;
use App\Support\Backup\OffsiteRestore;
use App\Support\Cms;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/** Uses its own database file, like BackupsAndImagesTest. */
class OffsiteBackupTest extends TestCase
{
    private const THEME = 'offsite-test-theme';

    private string $dbFile;

    private User $admin;

    /** @var list<string> bodies Telegram received */
    private array $sent = [];

    private mixed $telegram = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dbFile = storage_path('framework/testing/offsite-test-'.uniqid().'.sqlite');
        File::ensureDirectoryExists(dirname($this->dbFile));
        touch($this->dbFile);
        config(['database.connections.sqlite.database' => $this->dbFile]);
        DB::purge('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]);
        Cms::flushMemoryCache();
        $this->cleanFiles();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();

        Http::fake(['api.telegram.org/*' => function (Request $request) {
            $this->sent[] = $request->body();
            if ($this->telegram === 'down') {
                throw new ConnectionException('timed out at https://api.telegram.org/bot123:abc/sendDocument');
            }

            return $this->telegram === 200
                ? Http::response(['ok' => true])
                : Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], $this->telegram);
        }]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        $this->cleanFiles();
        foreach (glob($this->dbFile.'*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function cleanFiles(): void
    {
        File::deleteDirectory(BackupManager::directory());
        File::deleteDirectory(base_path('themes/'.self::THEME));
        File::deleteDirectory(storage_path('app/private/replaced/theme/'.self::THEME));
    }

    private function connectTelegram(): void
    {
        Cms::setSetting('notify_telegram_chat_id', '42', 'notifications');
        Cms::setSetting('notify_telegram_token_enc', Crypt::encryptString('123:abc'), 'notifications');
    }

    private function turnOn(): string
    {
        $this->connectTelegram();
        $code = OffsiteBackup::makeCode();
        OffsiteBackup::all()['telegram']->turn(true);

        return $code;
    }

    private function visit(): void
    {
        Cms::flushMemoryCache();
        $this->get('/')->assertOk();
    }

    /** The locked file inside the last upload to Telegram. */
    private function sentFile(): string
    {
        $body = end($this->sent);
        $start = strpos($body, "MUDAH-LOCKED-1\n");
        $this->assertNotFalse($start);
        $boundary = substr($body, 0, strpos($body, "\r\n"));
        $path = $this->dbFile.'.'.uniqid().'.locked';
        file_put_contents($path, substr($body, $start, strpos($body, "\r\n".$boundary, $start) - $start));

        return $path;
    }

    private function restore(string $file, string $code, string $password = 'password')
    {
        return $this->actingAs($this->admin->fresh())->post(route('admin.system.backups.restore'), [
            'backup_file' => new UploadedFile($file, 'backup.locked', null, null, true),
            'recovery_code' => $code,
            'current_password' => $password,
        ]);
    }

    private function leftovers(): array
    {
        return array_values(array_filter(
            array_map('basename', glob(BackupManager::workFolder().'/{offsite,open,upload}-*', GLOB_BRACE) ?: [])
        ));
    }

    /** @return list<array{int}> */
    public static function sizes(): array
    {
        return [[0], [1], [1024 * 1024 - 1], [1024 * 1024], [1024 * 1024 + 1], [3 * 1024 * 1024]];
    }

    #[DataProvider('sizes')]
    public function test_a_locked_file_opens_only_whole_and_with_its_code(int $size): void
    {
        [$plain, $locked, $open] = array_map(fn ($n) => $this->dbFile.'.'.$n, ['plain', 'locked', 'open']);
        file_put_contents($plain, $size ? random_bytes($size) : '');
        $code = LockedFile::newCode();
        LockedFile::lock($plain, $locked, $code);

        LockedFile::unlock($locked, $open, ' '.strtolower(str_replace('-', ' ', $code)));
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $open));

        $whole = file_get_contents($locked);
        $piece = 1024 * 1024 + 16;
        $damaged = ['cut' => substr($whole, 0, -1), 'longer' => $whole.'x', 'changed' => substr($whole, 0, -1).chr(ord($whole[-1]) ^ 1), 'header only' => substr($whole, 0, 63)];
        if ($size > 2 * 1024 * 1024) {
            $damaged['last piece missing'] = substr($whole, 0, 63 + 2 * $piece);
            $damaged['pieces swapped'] = substr($whole, 0, 63).substr($whole, 63 + $piece, $piece).substr($whole, 63, $piece).substr($whole, 63 + 2 * $piece);
        }
        foreach ($damaged as $what => $bytes) {
            file_put_contents($locked, $bytes);
            $this->assertSame(__('cms.offsite.damaged'), $this->failure(fn () => LockedFile::unlock($locked, $open, $code)), $what);
        }
        file_put_contents($locked, $whole);
        foreach (['', 'ABC', LockedFile::newCode()] as $wrong) {
            $this->assertSame(__('cms.offsite.wrong_code'), $this->failure(fn () => LockedFile::unlock($locked, $open, $wrong)));
        }
    }

    public function test_a_full_disk_is_reported_and_not_mistaken_for_a_finished_copy(): void
    {
        if (! file_exists('/dev/full')) {
            $this->markTestSkipped('Needs /dev/full (Linux).');
        }
        file_put_contents($plain = $this->dbFile.'.plain', random_bytes(1000));
        $this->assertSame(__('cms.system.backup_no_space'), $this->failure(fn () => LockedFile::lock($plain, '/dev/full', LockedFile::newCode())));
    }

    private function failure(callable $do): ?string
    {
        try {
            $do();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function test_turning_it_on_needs_the_password_shows_the_code_and_sends_the_first_copy(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.system.index'))->assertOk()->assertSee(__('cms.offsite.connect_link', ['place' => 'Telegram']));
        $this->connectTelegram();
        $this->get(route('admin.system.index'))->assertOk()->assertSee(__('cms.offsite.turn_on', ['place' => 'Telegram']));

        $this->post(route('admin.system.offsite.code'), ['place' => 'telegram', 'current_password' => 'wrong'])->assertSessionHasErrors('offsite');
        $this->assertNull(OffsiteBackup::code());

        $page = $this->post(route('admin.system.offsite.code'), ['place' => 'telegram', 'current_password' => 'password'])->assertOk();
        $code = OffsiteBackup::code();
        $page->assertSee($code)->assertSee(__('cms.offsite.turn_on_send'));
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($code, (string) DB::table('settings')->pluck('value')->implode(' '));

        $this->post(route('admin.system.offsite.on', 'telegram'))->assertSessionHasErrors('code_saved');
        $this->assertSame([], $this->sent);
        $this->post(route('admin.system.offsite.on', 'telegram'), ['code_saved' => '1'])->assertSessionHas('success');
        $this->assertCount(1, $this->sent);
        $this->get(route('admin.system.index'))->assertOk()->assertSee(__('cms.offsite.send_now'))->assertDontSee($code);

        // Asking again shows the same code; only the tick makes a new one.
        $this->post(route('admin.system.offsite.code'), ['current_password' => 'password'])->assertSee($code);
        $this->post(route('admin.system.offsite.code'), ['current_password' => 'password', 'new_code' => '1', 'code_version' => OffsiteBackup::codeVersion()])->assertDontSee($code);
        $this->assertNotSame($code, OffsiteBackup::code());

        $this->post(route('admin.system.offsite.off', 'telegram'))->assertSessionHas('success');
        $this->post(route('admin.system.offsite.send', 'telegram'))->assertNotFound();
        $this->post(route('admin.system.offsite.send', 'nowhere'))->assertNotFound();
    }

    public function test_only_a_super_admin_can_use_it(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        foreach (['code' => [], 'on' => 'telegram', 'off' => 'telegram', 'send' => 'telegram'] as $action => $place) {
            $status = $this->actingAs($editor)->post(route('admin.system.offsite.'.$action, $place), ['current_password' => 'password'])->status();
            $this->assertContains($status, [302, 403]);
        }
        $this->assertNull(OffsiteBackup::code());
        $this->assertFalse(OffsiteBackup::all()['telegram']->isOn());
    }

    public function test_ordinary_visits_send_one_copy_a_day_with_a_monthly_reminder(): void
    {
        $this->travelTo('2027-01-30 10:00:00');
        $this->turnOn();
        $this->visit();
        $this->visit();
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString('name="disable_notification"', $this->sent[0]);
        $this->assertStringNotContainsString(__('cms.offsite.reminder'), $this->sent[0]);

        $this->travelTo('2027-01-31 10:00:00');
        $this->visit();
        $this->assertCount(2, $this->sent);
        $this->assertStringNotContainsString(__('cms.offsite.reminder'), $this->sent[1]);

        $this->travelTo('2027-02-01 10:00:00');
        $this->visit();
        $this->assertStringContainsString(__('cms.offsite.reminder'), $this->sent[2]);
        $this->travelTo('2027-02-02 10:00:00');
        $this->visit();
        $this->assertStringNotContainsString(__('cms.offsite.reminder'), $this->sent[3]);
        $this->assertSame([], $this->leftovers());
    }

    public function test_when_telegram_fails_the_visitor_sees_nothing_and_the_owner_is_told(): void
    {
        $this->turnOn();
        foreach (['down', 403] as $answer) {
            $this->telegram = $answer;
            $this->visit();
            $this->visit();
            $this->travel(2)->hours();
            $this->travel(1)->minutes();
        }
        $this->assertCount(2, $this->sent);

        Cms::flushMemoryCache();
        $problem = OffsiteBackup::all()['telegram']->problem();
        $this->assertNotNull($problem);
        $this->assertStringNotContainsString('123:abc', $problem.json_encode(OffsiteBackup::all()['telegram']->state()));
        $this->telegram = 200;
        // The dashboard shows it; that same page view then tries again and succeeds.
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee($problem);
        $this->assertCount(3, $this->sent);
        Cms::flushMemoryCache();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee(__('cms.offsite.dashboard_problem'));
        $this->assertSame([], $this->leftovers());
    }

    public function test_after_three_quick_retries_it_waits_a_day(): void
    {
        $this->turnOn();
        $this->telegram = 'down';
        for ($i = 0; $i < 12; $i++) {
            $this->visit();
            $this->travel(121)->minutes();
        }
        $this->assertCount(4, $this->sent);
    }

    public function test_two_at_once_send_one_copy(): void
    {
        $this->turnOn();
        $lock = Cache::lock('offsite-telegram', 60);
        $lock->get();
        $this->actingAs($this->admin)->post(route('admin.system.offsite.send', 'telegram'))
            ->assertSessionHasErrors(['offsite' => __('cms.offsite.busy')]);
        $this->assertSame([], $this->sent);
        $lock->release();
    }

    public function test_visitors_at_the_same_moment_send_one_copy_while_the_database_is_busy(): void
    {
        $this->turnOn();
        $env = ['APP_KEY' => config('app.key'), 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->dbFile, 'DB_URL' => '',
            'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'CMS_UPDATE_ALERTS' => 'false', 'TEST_RELEASE' => '[]'] + getenv();
        $db = new PDO('sqlite:'.$this->dbFile);
        $running = $visitors = [];
        try {
            for ($i = 0; $i < 5; $i++) {
                $running[] = proc_open([PHP_BINARY, base_path('tests/scripts/version-check-visitor.php')], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path(), $env);
                $visitors[] = $pipes;
            }
            foreach ($visitors as $pipes) {
                $this->assertSame("ready\n", fgets($pipes[1]));
            }
            $db->exec('begin immediate');
            foreach ($visitors as $pipes) {
                fwrite($pipes[0], "go\n");
            }
            usleep(700_000);
            $db->exec('commit');
            $this->assertSame("sent\n", implode('', array_map(fn ($pipes) => stream_get_contents($pipes[1]).stream_get_contents($pipes[2]), $visitors)));
        } finally {
            array_map(fn ($process) => [proc_terminate($process), proc_close($process)], $running);
        }
        Cms::flushMemoryCache();
        $this->assertNull(OffsiteBackup::all()['telegram']->problem());
        $this->assertGreaterThan(0, OffsiteBackup::all()['telegram']->state()['sent']);
    }

    public function test_a_send_the_host_stopped_is_noticed_and_not_repeated_on_every_visit(): void
    {
        $this->turnOn();
        Cms::setSetting('offsite_telegram_state', json_encode(['started' => time() - 1000]), 'technical');
        Cms::setSetting('offsite_telegram_next', (string) (time() + 80000), 'technical');
        $this->visit();
        $this->assertSame([], $this->sent);
        $this->assertSame(__('cms.offsite.stopped'), OffsiteBackup::all()['telegram']->problem());
    }

    public function test_hand_edited_state_does_not_break_the_pages(): void
    {
        $this->turnOn();
        foreach (['not json', '[]', '"x"', '{"sent":"yes","started":[],"error":{},"failures":"x"}', 'null'] as $state) {
            Cms::setSetting('offsite_telegram_state', $state, 'technical');
            Cms::setSetting('offsite_telegram_next', 'soon', 'technical');
            Cms::flushMemoryCache();
            $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk();
            $this->get(route('admin.dashboard'))->assertOk();
        }
    }

    public function test_the_daily_backup_on_the_server_also_runs_from_ordinary_visits(): void
    {
        Cms::setSetting('backup_auto', '1', 'technical');
        $this->visit();
        $this->visit();
        $this->assertSame(['auto'], array_column(BackupManager::list(), 'kind'));
    }

    public function test_the_copy_restores_on_another_site_with_another_key(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $code = $this->turnOn();
        $theme = base_path('themes/'.self::THEME);
        File::copyDirectory(base_path('themes/starter'), $theme);
        File::put($theme.'/theme.json', json_encode(['slug' => self::THEME] + json_decode(File::get($theme.'/theme.json'), true)));
        $this->admin->forceFill(['two_factor_secret' => Crypt::encryptString('SECRET2FA')])->save();
        Post::query()->firstOrFail()->forceFill(['title' => 'Only in the backup'])->save();
        $this->visit();
        $file = $this->sentFile();
        $this->assertStringNotContainsString('Only in the backup', file_get_contents($file));

        // Another site: other key, no such theme, other content.
        $this->admin->forceFill(['two_factor_secret' => null])->save();
        Post::query()->update(['title' => 'New site']);
        File::deleteDirectory($theme);
        $key = 'base64:'.base64_encode(random_bytes(32));
        config(['app.key' => $key]);
        Crypt::swap(new Encrypter(base64_decode(substr($key, 7)), 'AES-256-CBC'));
        Cms::flushMemoryCache();

        $this->restore($file, '')->assertSessionHasErrors(['restore' => __('cms.offsite.enter_code')]);
        $this->restore($file, LockedFile::newCode())->assertSessionHasErrors(['restore' => __('cms.offsite.wrong_code')]);
        $this->restore($file, $code, 'wrong')->assertSessionHasErrors();
        $this->assertSame(0, Post::query()->where('title', 'Only in the backup')->count());
        $this->assertDirectoryDoesNotExist($theme);

        $this->restore($file, $code)->assertSessionHasNoErrors()->assertRedirect(route('login'));
        Cms::flushMemoryCache();
        $this->assertSame(1, Post::query()->where('title', 'Only in the backup')->count());
        $this->assertSame('SECRET2FA', Crypt::decryptString((string) DB::table('users')->where('id', $this->admin->id)->value('two_factor_secret')));
        $this->assertSame($code, OffsiteBackup::code());
        $this->assertSame(0, OffsiteBackup::all()['telegram']->state()['started']);
        $this->assertFileExists($theme.'/theme.json');
        $this->assertSame([], $this->leftovers());
    }

    public function test_a_copy_too_big_to_upload_can_be_picked_from_the_backup_folder(): void
    {
        $code = $this->turnOn();
        Post::query()->firstOrFail()->forceFill(['title' => 'Only in the backup'])->save();
        $this->visit();
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk();
        File::copy($this->sentFile(), BackupManager::directory().'/kedai (1).locked');
        File::put(BackupManager::directory().'/notes.txt', 'x');
        Post::query()->update(['title' => 'Later']);

        $this->get(route('admin.system.index'))->assertOk()->assertSee('kedai (1).locked')->assertDontSee('notes.txt');
        $data = ['saved_backup' => 'kedai (1).locked', 'current_password' => 'password'];
        $this->post(route('admin.system.backups.restore'), $data)->assertSessionHasErrors(['restore' => __('cms.offsite.enter_code')]);
        $this->post(route('admin.system.backups.restore'), ['saved_backup' => '../saved/kedai (1).locked'] + $data)->assertSessionHasErrors(['restore' => __('cms.system.restore_pick')]);
        $this->post(route('admin.system.backups.restore'), $data + ['recovery_code' => $code])->assertRedirect(route('login'));
        $this->assertSame(1, Post::query()->where('title', 'Only in the backup')->count());

        $this->actingAs($this->admin->fresh())->delete(route('admin.system.backups.delete', 'kedai (1).locked'))->assertSessionHasNoErrors();
        $this->assertNotContains('locked', array_column(BackupManager::list(), 'kind'));
    }

    public function test_a_copy_over_the_limit_is_not_sent_and_says_so(): void
    {
        $this->turnOn();
        $folder = base_path('themes/'.self::THEME);
        File::ensureDirectoryExists($folder);
        for ($i = 0; $i < 50; $i++) {
            File::append($folder.'/big.bin', random_bytes(1_000_000));
        }
        $this->visit();
        $this->assertSame([], $this->sent);
        $this->assertStringContainsString('49 MB', (string) OffsiteBackup::all()['telegram']->problem());
        $this->assertSame([], $this->leftovers());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badBackups(): array
    {
        return [
            'newer version' => [['version' => '99.0.0'], 'newer'],
            'newer format' => [['format' => 2], 'newer'],
            'no key' => [['app_key' => null], 'damaged'],
            'odd key' => [['app_key' => 'base64:short'], 'damaged'],
        ];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('badBackups')]
    public function test_backups_it_cannot_use_change_nothing(array $change, string $error): void
    {
        $code = $this->turnOn();
        $this->visit();
        $zipPath = $this->dbFile.'.zip';
        LockedFile::unlock($this->sentFile(), $zipPath, $code);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $details = $change + json_decode($zip->getFromName(OffsiteRestore::DETAILS), true);
        $zip->addFromString(OffsiteRestore::DETAILS, json_encode($details));
        $zip->close();
        LockedFile::lock($zipPath, $locked = $this->dbFile.'.bad', $code);

        $this->restore($locked, $code)->assertSessionHasErrors(['restore' => __('cms.offsite.'.$error, ['version' => $details['version']])]);
        $this->assertSame([], BackupManager::list());
        $this->assertSame([], $this->leftovers());
    }

    public function test_an_unsafe_theme_in_a_backup_is_left_out_and_named(): void
    {
        $code = $this->turnOn();
        $this->visit();
        $zipPath = $this->dbFile.'.zip';
        LockedFile::unlock($this->sentFile(), $zipPath, $code);
        $zip = new ZipArchive;
        $zip->open($zipPath);
        $zip->addFromString('themes/'.self::THEME.'/theme.json', '{"name":"x","slug":"'.self::THEME.'"}');
        $zip->addFromString('themes/'.self::THEME.'/shell.php', '<?php echo 1;');
        $zip->addFromString('themes/../../evil.txt', 'x');
        $zip->close();
        LockedFile::lock($zipPath, $locked = $this->dbFile.'.bad', $code);

        $this->restore($locked, $code)->assertRedirect(route('login'))
            ->assertSessionHas('status', fn ($text) => str_contains($text, self::THEME));
        $this->assertDirectoryDoesNotExist(base_path('themes/'.self::THEME));
        $this->assertFileDoesNotExist(dirname(base_path()).'/evil.txt');
    }

    public function test_a_restore_keeps_a_newer_add_on_that_came_with_an_update(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $code = $this->turnOn();
        $this->visit();
        $file = $this->sentFile();
        $info = base_path('addons/announcement-bar/addon.json');
        $before = File::get($info);
        try {
            File::put($info, str_replace('"version": "1.0.0"', '"version": "9.9.9"', $before));
            $this->restore($file, $code)->assertSessionHasNoErrors()->assertRedirect(route('login'));
            $this->assertStringContainsString('"version": "9.9.9"', File::get($info));

            // An older one is still replaced by the one in the backup.
            File::put($info, str_replace('"version": "1.0.0"', '"version": "0.9.0"', $before));
            $this->restore($file, $code)->assertSessionHasNoErrors()->assertRedirect(route('login'));
            $this->assertStringContainsString('"version": "1.0.0"', File::get($info));
        } finally {
            File::put($info, $before);
            File::deleteDirectory(storage_path('app/private/replaced/addon/announcement-bar'));
        }
    }

    public function test_the_recovery_code_is_not_kept_when_the_form_comes_back(): void
    {
        $this->actingAs($this->admin)->post(route('admin.system.backups.restore'), ['recovery_code' => str_repeat('A', 101)])->assertSessionHasErrors('recovery_code');
        $this->assertArrayNotHasKey('recovery_code', session('_old_input', []));
    }
}
