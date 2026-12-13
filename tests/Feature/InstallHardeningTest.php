<?php

namespace Tests\Feature;

use App\Console\Commands\PackageCpanelCommand;
use App\Models\Setting;
use App\Models\User;
use App\Support\Cms;
use App\Support\Installer;
use App\Support\SiteMode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ReflectionMethod;
use Tests\TestCase;

class InstallHardeningTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $envPath;

    private string $lockPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/mudah-install-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->dir);
        $this->envPath = $this->dir.'/.env';
        $this->lockPath = $this->dir.'/installed.lock';
        File::put($this->envPath, "APP_NAME=\"Mudah CMS\"\nAPP_KEY=".config('app.key')."\nAPP_URL=http://localhost\n");

        config(['cms.env_path' => $this->envPath, 'cms.install_lock_path' => $this->lockPath]);
        Cms::flushMemoryCache();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function installPayload(array $overrides = []): array
    {
        return array_merge([
            'site_locale' => 'en',
            'site_mode' => SiteMode::MODE_BUSINESS,
            'site_title' => 'Kopi Sentral',
            'admin_name' => 'Owner',
            'admin_email' => 'owner@kopisentral.test',
            'admin_password' => 'Kopi-Sentral-2026',
            'admin_password_confirmation' => 'Kopi-Sentral-2026',
            'site_url' => 'https://kopisentral.test',
            'load_demo' => '0',
        ], $overrides);
    }

    public function test_missing_key_is_created_and_saved_on_first_request(): void
    {
        config(['app.key' => '']);

        $this->get('/up')->assertOk();

        $this->assertMatchesRegularExpression('/^base64:.{40,}$/', (string) config('app.key'));
        $this->assertStringContainsString('APP_KEY='.config('app.key'), File::get($this->envPath));
    }

    public function test_site_refuses_to_run_without_a_key_it_cannot_save(): void
    {
        config(['app.key' => '', 'cms.env_path' => $this->dir.'/missing/.env']);

        $this->get('/')
            ->assertStatus(503)
            ->assertSee(__('cms.install.key_missing_title'));
    }

    public function test_shipped_release_key_is_replaced_before_setup(): void
    {
        $shipped = config('app.key');
        File::append($this->envPath, Installer::PENDING_KEY_FLAG."=true\n");

        $this->get('/install')->assertRedirect(route('install.show'));

        $env = File::get($this->envPath);
        $this->assertStringNotContainsString(Installer::PENDING_KEY_FLAG, $env);
        $this->assertStringNotContainsString('APP_KEY='.$shipped, $env);
        $this->assertFalse(Installer::hasPendingReleaseKey());
    }

    public function test_lock_file_keeps_installer_closed_even_without_a_database_flag(): void
    {
        $this->assertFalse(SiteMode::isSetupCompleted());
        $this->get('/install')->assertOk();

        File::put($this->lockPath, 'installed');

        $this->assertTrue(SiteMode::isSetupCompleted());
        $this->get('/install')->assertNotFound();
        $this->post('/install', $this->installPayload())->assertNotFound();
    }

    public function test_existing_installs_get_a_lock_file_automatically(): void
    {
        $this->seed();

        $this->assertTrue(SiteMode::isSetupCompleted());
        $this->assertFileExists($this->lockPath);
    }

    public function test_web_installer_rejects_weak_passwords_and_bad_site_addresses(): void
    {
        $this->post('/install', $this->installPayload([
            'admin_password' => 'password',
            'admin_password_confirmation' => 'password',
        ]))->assertSessionHasErrors('admin_password');

        foreach (['javascript:alert(1)', 'kopisentral.test', 'https://evil.test/"><script>', 'ftp://kopisentral.test'] as $bad) {
            $this->post('/install', $this->installPayload(['site_url' => $bad]))->assertSessionHasErrors('site_url');
        }

        $this->assertSame('https://kopisentral.test/shop', Installer::normalizeSiteUrl('HTTPS://KopiSentral.test/shop/?utm=1#top'));
        $this->assertFalse(SiteMode::isSetupCompleted());
    }

    public function test_web_installer_saves_typed_site_address_removes_demo_logins_and_locks(): void
    {
        $this->seed();
        Cms::setSetting('setup_completed', '0', 'technical');
        File::delete($this->lockPath);

        $this->withHeader('Host', 'attacker.test')
            ->post('/install', $this->installPayload())
            ->assertRedirect(route('admin.dashboard'));

        $this->assertStringContainsString('APP_URL=https://kopisentral.test', File::get($this->envPath));
        $this->assertStringNotContainsString('attacker.test', File::get($this->envPath));
        $this->assertSame(0, User::whereIn('email', Installer::DEMO_EMAILS)->count());
        $this->assertTrue(User::where('email', 'owner@kopisentral.test')->firstOrFail()->isSuperAdmin());
        $this->assertFileExists($this->lockPath);
    }

    public function test_cli_installer_refuses_default_credentials_and_removes_demo_logins(): void
    {
        $this->seed();
        Cms::setSetting('setup_completed', '0', 'technical');
        File::delete($this->lockPath);

        $this->artisan('cms:install', ['--no-interaction' => true])->assertFailed();
        $this->artisan('cms:install', ['--no-interaction' => true, '--admin-email' => 'admin@example.com', '--admin-password' => 'Kopi-Sentral-2026'])->assertFailed();
        $this->artisan('cms:install', ['--no-interaction' => true, '--admin-email' => 'owner@kopisentral.test', '--admin-password' => 'password'])->assertFailed();

        $this->artisan('cms:install', [
            '--no-interaction' => true,
            '--admin-email' => 'owner@kopisentral.test',
            '--admin-password' => 'Kopi-Sentral-2026',
            '--no-demo' => true,
        ])->assertSuccessful();

        $this->assertSame(0, User::whereIn('email', Installer::DEMO_EMAILS)->count());
        $this->assertFileExists($this->lockPath);
    }

    public function test_seeder_creates_demo_logins_only_for_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        try {
            (new DatabaseSeeder)->run();
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(0, User::count());
        $this->assertNull(Setting::where('key', 'setup_completed')->value('value'));
        $this->assertFalse(SiteMode::isSetupCompleted());
    }

    public function test_rotate_key_re_encrypts_saved_secrets_and_two_factor_data(): void
    {
        $this->seed();
        $oldKey = (string) config('app.key');

        Cms::setSetting('notify_smtp_password_enc', Crypt::encryptString('smtp-secret'), 'notifications');
        Cms::setSetting('ai_api_key_enc', 'not-a-valid-payload', 'ai');
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP')])->save();
        DB::table('sessions')->insert(['id' => 'old-session', 'payload' => 'x', 'last_activity' => time()]);

        $this->artisan('cms:rotate-key', ['--force' => true])->assertSuccessful();

        $newKey = (string) config('app.key');
        $this->assertNotSame($oldKey, $newKey);
        $this->assertStringContainsString('APP_KEY='.$newKey, File::get($this->envPath));

        $new = new Encrypter(base64_decode(substr($newKey, 7)), config('app.cipher'));
        $this->assertSame('smtp-secret', $new->decryptString(Setting::where('key', 'notify_smtp_password_enc')->value('value')));
        $this->assertSame('JBSWY3DPEHPK3PXP', $new->decryptString((string) DB::table('users')->where('id', $admin->id)->value('two_factor_secret')));
        $this->assertSame('not-a-valid-payload', Setting::where('key', 'ai_api_key_enc')->value('value'));
        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_rotate_key_changes_nothing_when_env_cannot_be_written(): void
    {
        $this->seed();
        $oldKey = (string) config('app.key');
        Cms::setSetting('notify_smtp_password_enc', $cipher = Crypt::encryptString('smtp-secret'), 'notifications');
        config(['cms.env_path' => $this->dir.'/missing/.env']);

        $this->artisan('cms:rotate-key', ['--force' => true])->assertFailed();

        $this->assertSame($oldKey, config('app.key'));
        $this->assertSame($cipher, Setting::where('key', 'notify_smtp_password_enc')->value('value'));
    }

    public function test_packager_never_ships_local_secrets_or_agent_notes(): void
    {
        $excluded = (new \ReflectionClassConstant(PackageCpanelCommand::class, 'ALWAYS_EXCLUDED_FILES'))->getValue();
        foreach (['.env', 'storage/app/mudah-installed.lock'] as $file) {
            $this->assertContains($file, $excluded);
        }
        $basenames = (new \ReflectionClassConstant(PackageCpanelCommand::class, 'EXCLUDED_BASENAMES'))->getValue();
        $this->assertContains('CLAUDE.md', $basenames);
        $this->assertContains('AGENTS.md', $basenames);

        $command = new PackageCpanelCommand;
        $env = (new ReflectionMethod($command, 'productionEnv'))->invoke($command);
        $this->assertMatchesRegularExpression('/^APP_KEY=$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);

        $dbPath = $this->dir.'/db.sqlite';
        $pdo = new \PDO('sqlite:'.$dbPath);
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        $isClean = new ReflectionMethod($command, 'isCleanDatabase');
        $this->assertTrue($isClean->invoke($command, $dbPath));
        $pdo->exec('INSERT INTO users (id) VALUES (1)');
        $this->assertFalse($isClean->invoke($command, $dbPath));
        $pdo = null;
    }

    public function test_root_htaccess_allows_ssl_validation_and_hides_agent_notes(): void
    {
        $htaccess = File::get(base_path('.htaccess'));

        $this->assertLessThan(strpos($htaccess, 'RewriteRule ^\. - [F,L]'), strpos($htaccess, '.well-known/acme-challenge'));
        $this->assertStringContainsString('AGENTS\.md', $htaccess);
    }
}
