<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\SecurityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Backup\FullBackup;
use App\Support\Cms;
use App\Support\Installer;
use App\Support\NotificationService;
use App\Support\SettingsVersion;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use RuntimeException;
use Tests\TestCase;

/** Problems found by the last full check before v1.1.8. */
class ThirdReleaseCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
        $this->dir = storage_path('framework/testing/third-check-'.Str::random(8));
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function form(User $user, array $changes = []): array
    {
        return $changes + ['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'is_active' => '1'];
    }

    public function test_a_new_super_admin_needs_the_password_of_the_one_adding_them(): void
    {
        $new = ['name' => 'New', 'email' => 'new@example.com', 'role' => User::ROLE_SUPER_ADMIN, 'password' => 'Str0ng-Passw0rd!x', 'password_confirmation' => 'Str0ng-Passw0rd!x', 'is_active' => '1'];
        foreach ([[], ['current_password' => 'wrong-password-1'], ['current_password' => ['password']]] as $typed) {
            $this->actingAs($this->admin)->post(route('admin.users.store'), $new + $typed)->assertSessionHasErrors('current_password');
        }
        $this->assertFalse(User::where('email', 'new@example.com')->exists());
        $this->assertNull(session()->getOldInput('current_password'));
        $this->assertNull(session()->getOldInput('password'));

        $outbox = $this->outbox();
        $this->actingAs($this->admin)->post(route('admin.users.store'), ['current_password' => 'password'] + $new)->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'new@example.com')->sole()->isSuperAdmin());
        $this->assertStringContainsString('new@example.com', $outbox->messages()->last()->getOriginalMessage()->getTextBody());

        // An editor's account is added as before.
        $this->post(route('admin.users.store'), ['email' => 'writer@example.com', 'role' => User::ROLE_EDITOR] + $new)->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'writer@example.com')->exists());
    }

    public function test_changing_how_an_account_signs_in_needs_your_own_password(): void
    {
        $before = $this->admin->password;
        foreach ([
            [$this->admin, ['password' => 'Taken-Passw0rd!x', 'password_confirmation' => 'Taken-Passw0rd!x']],
            [$this->admin, ['email' => 'taken@example.com']],
            [$this->editor, ['role' => User::ROLE_SUPER_ADMIN]],
            [$this->editor, ['email' => 'taken@example.com']],
            [$off = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => false]), []],
        ] as [$user, $changes]) {
            $this->actingAs($this->admin)->put(route('admin.users.update', $user), $this->form($user, $changes))->assertSessionHasErrors('current_password');
        }
        $this->assertSame($before, $this->admin->fresh()->password);
        $this->assertSame('admin@example.com', $this->admin->fresh()->email);
        $this->assertSame(User::ROLE_EDITOR, $this->editor->fresh()->role);
        $this->assertFalse($off->fresh()->is_active);
        $this->assertSame(0, SecurityLog::where('event', 'user_updated')->count());

        // A name, or switching an account off, needs no password and sends no alert.
        $outbox = $this->outbox();
        $this->put(route('admin.users.update', $this->editor), $this->form($this->editor, ['name' => 'Renamed', 'is_active' => '0']))->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $this->editor->fresh()->name);
        $this->assertCount(0, $outbox->messages());

        $this->put(route('admin.users.update', $this->admin), $this->form($this->admin, [
            'password' => 'Fresh-Passw0rd!x', 'password_confirmation' => 'Fresh-Passw0rd!x', 'current_password' => 'password',
        ]))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Fresh-Passw0rd!x', $this->admin->fresh()->password));
        $this->assertCount(1, $outbox->messages());
        $this->assertStringNotContainsString('Fresh-Passw0rd!x', $outbox->messages()->last()->toString());
    }

    public function test_a_saved_mail_password_is_never_kept_for_another_server(): void
    {
        $mail = ['notify_email_mode' => 'smtp', 'notify_smtp_host' => 'mail.kedai.test', 'notify_smtp_port' => '465', 'notify_smtp_encryption' => 'ssl', 'notify_smtp_username' => 'me'];
        NotificationService::saveConfig($mail + ['notify_smtp_password' => 'mailbox-secret']);
        Cms::flushMemoryCache();
        $save = fn (array $changes) => $this->actingAs($this->admin)->put(route('admin.settings.update'), $changes + $mail + ['site_title' => 'Kedai', 'active_theme' => 'starter', 'site_locale' => 'en', 'notifications_settings_present' => '1']);
        $saved = fn (): string => (string) Setting::where('key', 'notify_smtp_password_enc')->value('value');
        $cipher = $saved();
        $this->assertNotSame('', $cipher);

        foreach ([['notify_smtp_host' => 'mail.other.test'], ['notify_smtp_port' => '2525'], ['notify_smtp_encryption' => 'none'], ['notify_smtp_host' => 'mail.other.test', 'notify_email_mode' => 'off'], ['notify_smtp_host' => '']] as $changes) {
            $save($changes)->assertSessionHasErrors('notify_smtp_password');
        }
        $this->assertSame('mail.kedai.test', Setting::where('key', 'notify_smtp_host')->value('value'));
        $this->assertSame($cipher, $saved());

        $save(['notify_smtp_host' => 'MAIL.kedai.test', 'notify_smtp_username' => 'someone'])->assertSessionHasNoErrors();
        $this->assertSame($cipher, $saved(), 'same server, so the password stays');

        // "None" stays None, so saving it again doesn't look like another server.
        $save(['notify_smtp_encryption' => 'none', 'notify_smtp_password' => 'mailbox-secret'])->assertSessionHasNoErrors();
        $this->assertSame('none', NotificationService::configSummary()['smtp_encryption']);
        $save(['notify_smtp_encryption' => 'none'])->assertSessionHasNoErrors();
        $this->assertNotSame('', $saved());

        // A save that skips the form's check still never keeps the old password for a new server.
        NotificationService::saveConfig(['notify_smtp_host' => 'mail.other.test'] + $mail);
        Cms::flushMemoryCache();
        $this->assertSame('', $saved());

        $save(['notify_smtp_host' => 'mail.new.test', 'notify_smtp_password' => 'new-secret'])->assertSessionHasNoErrors();
        $this->assertNotSame('', $saved());
        $save(['notify_smtp_host' => 'mail.third.test', 'notify_clear_smtp_password' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('', $saved());
    }

    public function test_files_of_a_stopped_full_backup_are_cleared_and_a_full_disk_is_noticed_first(): void
    {
        $this->app->useStoragePath($this->dir);
        $backups = $this->dir.'/app/private/backups';
        File::ensureDirectoryExists($backups.'/saved');
        $token = 'test'.Str::random(8);
        $old = [$backups.'/full-'.$token.'.zip', $backups.'/upload-'.$token.'.sqlite', $backups.'/saved/cms-auto-2001-01-01-000000.sqlite.part', $backups.'/full-'.$token.'.zip.a1B2c3', $backups.'/full-'.$token.'.sqlite'];
        $kept = [$backups.'/full-'.$token.'-now.zip', $backups.'/saved/cms-manual-2001-01-01-000000.sqlite'];
        foreach ([...$old, ...$kept] as $file) {
            File::put($file, 'x');
            touch($file, time() - 7200);
        }
        touch($kept[0]);
        BackupManager::clearLeftovers();
        foreach ($old as $file) {
            $this->assertFileDoesNotExist($file);
        }
        foreach ($kept as $file) {
            $this->assertFileExists($file);
        }

        BackupManager::requireSpace(1);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(__('cms.system.backup_no_space'));
        BackupManager::requireSpace(PHP_INT_MAX);
    }

    public function test_a_full_backup_still_holds_the_database_and_the_sites_own_files(): void
    {
        $this->app->useStoragePath($this->dir);
        $database = $this->dir.'/site.sqlite';
        (new \PDO('sqlite:'.$database))->exec('CREATE TABLE t (a); INSERT INTO t VALUES (1)');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $database]);

        $leftover = $this->dir.'/app/private/backups/full-stopped.zip';
        File::ensureDirectoryExists(dirname($leftover));
        File::put($leftover, 'x');
        touch($leftover, time() - 7200);

        $path = FullBackup::build();
        $this->assertFileDoesNotExist($leftover);
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            foreach (['database/database.sqlite', 'RESTORE.txt', 'themes/starter/theme.json'] as $name) {
                $this->assertNotFalse($zip->locateName($name), $name);
            }
            $zip->close();
            $this->assertSame([], glob(dirname($path).'/*.sqlite'));
        } finally {
            File::delete($path);
        }
    }

    public function test_the_sitemap_leaves_the_text_of_articles_in_the_database(): void
    {
        Post::create(['title' => 'Long', 'slug' => 'long-article', 'body' => 'secret-body', 'status' => 'published', 'published_at' => now()->subDay()]);
        DB::enableQueryLog();
        $this->get('/sitemap.xml')->assertOk()->assertSee('long-article');
        foreach (DB::getQueryLog() as $query) {
            if (preg_match('/from "(posts|pages)"/', $query['query'])) {
                $this->assertStringNotContainsString('select *', $query['query']);
            }
        }
    }

    public function test_there_is_one_home_page_and_an_extra_one_can_be_deleted(): void
    {
        Page::query()->where('is_home', true)->delete();
        $attributes = ['title' => 'Home', 'slug' => 'home-one', 'body' => '', 'sections_json' => '[]', 'status' => Page::STATUS_DRAFT, 'show_in_nav' => false, 'nav_order' => 0];
        $home = Page::homeOrCreate($attributes);
        // What the second of two simultaneous requests does: it saw no home page either.
        $again = Page::homeOrCreate(['slug' => 'home-two'] + $attributes);
        $this->assertSame($home->id, $again->id);
        $this->assertSame(1, Page::where('is_home', true)->count());
        $this->assertNotNull($home->created_at);
        $this->assertFalse($home->show_in_nav);

        $extra = Page::create(['slug' => 'home-extra', 'is_home' => true] + $attributes);
        $list = $this->actingAs($this->admin)->get(route('admin.pages.index'))->assertOk()->getContent();
        $button = fn (Page $page): string => 'action="'.route('admin.pages.destroy', $page).'" data-confirm';
        $this->assertStringContainsString($button($extra), $list);
        $this->assertStringNotContainsString($button($home), $list);

        $this->delete(route('admin.pages.destroy', $home))->assertSessionHasErrors('page');
        $this->delete(route('admin.pages.destroy', $extra))->assertSessionHasNoErrors();
        $this->assertSame([$home->id], Page::where('is_home', true)->pluck('id')->all());
    }

    public function test_env_is_replaced_whole_or_left_alone(): void
    {
        $env = $this->dir.'/.env';
        config(['cms.env_path' => $env]);
        File::put($env, "APP_NAME=Kedai\nAPP_KEY=old\n");
        $inode = fileinode($env);
        $this->assertTrue(Installer::writeEnv(['APP_KEY' => 'new']));
        clearstatcache();
        $this->assertNotSame($inode, fileinode($env), 'swapped for a finished file, not written over');
        $this->assertSame("APP_NAME=Kedai\nAPP_KEY=new\n", File::get($env));
        $this->assertSame(['.env'], array_values(array_diff((array) scandir($this->dir), ['.', '..'])), 'no second file with secrets stays behind');
        if (DIRECTORY_SEPARATOR === '/') {
            chmod($env, 0600);
            $this->assertTrue(Installer::writeEnv(['APP_KEY' => 'newer']));
            $this->assertSame(0600, fileperms($env) & 0777);
        }
    }

    /** Windows refuses to swap a file another program has open, as Docker does for a mounted .env. */
    public function test_env_that_cannot_be_swapped_is_written_over(): void
    {
        $env = $this->dir.'/.env';
        config(['cms.env_path' => $env]);
        File::put($env, "APP_KEY=old\n");
        $open = fopen($env, 'r');
        try {
            $this->assertTrue(Installer::writeEnv(['APP_KEY' => 'new']));
        } finally {
            fclose($open);
        }
        $this->assertSame("APP_KEY=new\n", File::get($env));
        $this->assertCount(3, (array) scandir($this->dir));
    }

    public function test_env_stays_as_it_was_when_the_disk_fills_up(): void
    {
        stream_wrapper_register('fulldisk', FullDisk::class);
        try {
            FullDisk::$files = ['fulldisk://site/.env' => "APP_KEY=old\n"];
            config(['cms.env_path' => 'fulldisk://site/.env']);
            $this->assertFalse(Installer::writeEnv(['APP_KEY' => 'a-much-longer-new-key']));
            $this->assertSame(['fulldisk://site/.env' => "APP_KEY=old\n"], FullDisk::$files);
        } finally {
            stream_wrapper_unregister('fulldisk');
        }
    }

    public function test_a_key_change_the_database_could_not_save_puts_the_old_key_back(): void
    {
        $env = $this->dir.'/.env';
        $key = (string) config('app.key');
        File::put($env, "APP_KEY={$key}\n");
        touch($this->dir.'/keys.sqlite');
        config(['cms.env_path' => $env, 'database.connections.keys' => ['driver' => 'sqlite', 'database' => $this->dir.'/keys.sqlite']]);
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('keys');
        try {
            DB::statement('create table settings (id integer primary key, "key" text, value text)');
            DB::table('settings')->insert(['key' => 'notify_smtp_password_enc', 'value' => Crypt::encryptString('smtp-secret')]);
            $keyAtSave = '';
            Event::listen(TransactionCommitting::class, function () use ($env, &$keyAtSave): void {
                $keyAtSave = File::get($env);
                throw new RuntimeException('database or disk is full');
            });
            $this->artisan('cms:rotate-key', ['--force' => true])->assertFailed();
            $this->assertStringNotContainsString($key, $keyAtSave, 'the new key was already in .env');
            $this->assertSame("APP_KEY={$key}\n", File::get($env));
            DB::purge('keys');
            $this->assertSame('smtp-secret', Crypt::decryptString((string) DB::table('settings')->value('value')));
        } finally {
            Event::forget(TransactionCommitting::class);
            DB::purge('keys');
            DB::setDefaultConnection($default);
        }
    }

    public function test_the_settings_check_locks_what_it_reads(): void
    {
        $queries = [];
        $grammar = new MySqlGrammar(DB::connection());
        $builder = Setting::query()->whereIn('group', ['design'])->lockForUpdate()->toBase();
        $this->assertStringEndsWith('for update', $grammar->compileSelect($builder));

        DB::connection()->setQueryGrammar(new class(DB::connection(), $queries) extends SQLiteGrammar
        {
            public function __construct($connection, private array &$locks)
            {
                parent::__construct($connection);
            }

            protected function compileLock(Builder $query, $value)
            {
                $this->locks[] = $value;

                return '';
            }
        });
        $version = SettingsVersion::forForm(SettingsVersion::DESIGN, new ViewErrorBag);
        $this->assertSame([], $queries);
        $this->assertFalse(SettingsVersion::changedSinceOpened(SettingsVersion::DESIGN, Request::create('/', 'POST', ['edit_version' => $version])));
        $this->assertSame([true], $queries);
    }

    private function outbox(): ArrayTransport
    {
        NotificationService::saveConfig(['notify_email_mode' => 'cpanel', 'notify_email_to' => 'owner@example.com']);
        Cms::flushMemoryCache();
        $outbox = new ArrayTransport;
        Mail::extend('sendmail', fn () => $outbox);

        return $outbox;
    }
}

/** A disk with room for a file's name but not for what goes in it. */
class FullDisk
{
    /** @var array<string, string> */
    public static array $files = [];

    /** @var resource|null */
    public $context;

    private string $path = '';

    private int $read = 0;

    public function stream_open(string $path, string $mode): bool
    {
        $this->path = $path;
        if (str_contains($mode, 'w')) {
            self::$files[$path] = '';
        }

        return isset(self::$files[$path]);
    }

    public function stream_read(int $count): string
    {
        $part = substr(self::$files[$this->path], $this->read, $count);
        $this->read += strlen($part);

        return $part;
    }

    public function stream_write(string $data): int
    {
        $fits = substr($data, 0, 5 - strlen(self::$files[$this->path]));
        self::$files[$this->path] .= $fits;

        return strlen($fits);
    }

    public function stream_eof(): bool
    {
        return $this->read >= strlen(self::$files[$this->path]);
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return true;
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return (array) $this->url_stat($this->path, 0);
    }

    /** @return array<string, int>|false */
    public function url_stat(string $path, int $flags): array|false
    {
        return isset(self::$files[$path]) ? ['mode' => 0100666, 'uid' => 0, 'gid' => 0, 'size' => strlen(self::$files[$path])] : false;
    }

    public function rename(string $from, string $to): bool
    {
        self::$files[$to] = self::$files[$from];

        return $this->unlink($from);
    }

    public function unlink(string $path): bool
    {
        unset(self::$files[$path]);

        return true;
    }
}
