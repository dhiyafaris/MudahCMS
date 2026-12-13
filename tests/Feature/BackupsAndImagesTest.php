<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Cms;
use App\Support\ImageVariants;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

/**
 * Backups need a real SQLite file, so this class uses its own temporary database
 * instead of the in-memory one the other tests share.
 */
class BackupsAndImagesTest extends TestCase
{
    private string $dbFile;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dbFile = storage_path('framework/testing/backup-test-'.uniqid().'.sqlite');
        File::ensureDirectoryExists(dirname($this->dbFile));
        touch($this->dbFile);
        config(['database.connections.sqlite.database' => $this->dbFile]);
        DB::purge('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]);
        Cms::flushMemoryCache();
        File::deleteDirectory(BackupManager::directory());

        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        File::deleteDirectory(BackupManager::directory());
        foreach (glob($this->dbFile.'*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function test_save_now_and_daily_backups_rotate(): void
    {
        $this->actingAs($this->admin)->post(route('admin.system.backups.save'))->assertRedirect();
        $this->assertSame(['manual'], array_column(BackupManager::list(), 'kind'));
        $this->assertNull(BackupManager::inspect(BackupManager::path(BackupManager::list()[0]['name'])));

        // Off by default: visiting the dashboard makes nothing.
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertCount(0, array_filter(BackupManager::list(), fn ($b) => $b['kind'] === 'auto'));

        $this->actingAs($this->admin)->post(route('admin.system.backups.auto'), ['backup_auto' => '1'])->assertRedirect();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertCount(1, array_filter(BackupManager::list(), fn ($b) => $b['kind'] === 'auto'));

        for ($i = 0; $i < 9; $i++) {
            $this->travel(1)->days();
            BackupManager::create('auto');
        }
        $this->assertCount(BackupManager::KEEP_AUTO, array_filter(BackupManager::list(), fn ($b) => $b['kind'] === 'auto'));

        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()
            ->assertSee(__('cms.system.save_now_btn'))
            ->assertSee(__('cms.system.kind_auto'))
            ->assertSee(__('cms.system.restore_btn'));
    }

    public function test_restore_from_a_saved_backup_brings_data_back_and_signs_everyone_out(): void
    {
        Cms::setSetting('site_title', 'Before', 'general');
        $name = BackupManager::create('manual');
        Cms::setSetting('site_title', 'After', 'general');
        DB::table('sessions')->insert(['id' => str_repeat('s', 40), 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin)
            ->post(route('admin.system.backups.restore'), ['saved_backup' => $name, 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('After', DB::table('settings')->where('key', 'site_title')->value('value'));

        $this->actingAs($this->admin)
            ->post(route('admin.system.backups.restore'), ['saved_backup' => $name, 'current_password' => 'password'])
            ->assertRedirect(route('login'));

        $this->assertSame('Before', DB::table('settings')->where('key', 'site_title')->value('value'));
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertGuest();
        $this->assertCount(1, array_filter(BackupManager::list(), fn ($b) => $b['kind'] === 'safety'));
        $this->assertTrue(SecurityLog::where('event', 'backup_restored')->exists());
    }

    public function test_restore_ends_remember_me_and_refuses_backups_made_with_another_key(): void
    {
        $name = BackupManager::create('manual');
        DB::table('users')->update(['remember_token' => 'from-before-restore']);
        $this->actingAs($this->admin)
            ->post(route('admin.system.backups.restore'), ['saved_backup' => $name, 'current_password' => 'password'])
            ->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('users')->whereNotNull('remember_token')->count());

        // A backup whose 2FA secret was encrypted with another key (e.g. before cms:rotate-key).
        $other = new Encrypter(random_bytes(32), 'AES-256-CBC');
        DB::table('users')->where('email', 'admin@example.com')->update([
            'two_factor_method' => 'totp',
            'two_factor_secret' => $other->encryptString('JBSWY3DPEHPK3PXP'),
        ]);
        $oldKeyBackup = BackupManager::create('manual');
        DB::table('users')->where('email', 'admin@example.com')->update(['two_factor_method' => null, 'two_factor_secret' => null]);
        Cms::setSetting('site_title', 'Kept', 'general');

        $this->actingAs($this->admin->fresh())
            ->from(route('admin.system.index'))
            ->post(route('admin.system.backups.restore'), ['saved_backup' => $oldKeyBackup, 'current_password' => 'password'])
            ->assertSessionHasErrors(['restore' => __('cms.system.restore_wrong_key')]);
        $this->assertSame('Kept', DB::table('settings')->where('key', 'site_title')->value('value'));
    }

    public function test_restore_refuses_files_that_are_not_healthy_cms_databases(): void
    {
        $post = fn (UploadedFile $file) => $this->actingAs($this->admin)
            ->from(route('admin.system.index'))
            ->post(route('admin.system.backups.restore'), ['backup_file' => $file, 'current_password' => 'password']);

        $post(UploadedFile::fake()->createWithContent('notes.sqlite', 'hello'))->assertSessionHasErrors('restore');

        $other = storage_path('framework/testing/other-'.uniqid().'.sqlite');
        $pdo = new PDO('sqlite:'.$other);
        $pdo->exec('CREATE TABLE notes (id INTEGER)');
        $pdo = null;
        $post(new UploadedFile($other, 'other.sqlite', null, null, true))->assertSessionHasErrors('restore');
        @unlink($other);

        // Path tricks in the saved backup name are refused.
        $post(UploadedFile::fake()->create('x.txt', 0))->assertSessionHasErrors('restore');
        $this->actingAs($this->admin)->delete(route('admin.system.backups.delete', '..%2F..%2F.env'))->assertNotFound();

        $this->assertSame(1, DB::table('users')->where('email', 'admin@example.com')->count());
    }

    public function test_uploads_get_smaller_webp_copies_used_in_srcset(): void
    {
        if (! ImageVariants::supported()) {
            $this->markTestSkipped('This PHP has no WebP support.');
        }

        $this->actingAs($this->admin)
            ->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('wide.jpg', 2000, 1000)]])
            ->assertRedirect();
        $media = Media::latest('id')->firstOrFail();
        $base = public_path(preg_replace('/\.jpg$/', '', $media->path));

        try {
            foreach (ImageVariants::WIDTHS as $w) {
                $this->assertFileExists($base.'-'.$w.'w.webp');
            }
            $attrs = ImageVariants::attributes('/'.$media->path);
            $this->assertStringContainsString('-480w.webp 480w', $attrs);
            $this->assertStringContainsString('/'.$media->path.' 2000w', $attrs);
            $this->assertSame('', ImageVariants::attributes('/uploads/../.env'));

            $this->actingAs($this->admin)->delete(route('admin.media.destroy', $media))->assertRedirect();
            $this->assertFileDoesNotExist($base.'-480w.webp');
        } finally {
            foreach (glob($base.'*') ?: [] as $file) {
                @unlink($file);
            }
        }
    }
}
