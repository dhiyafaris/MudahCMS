<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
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

    public function test_restoring_an_old_backup_does_not_empty_its_trash(): void
    {
        Cms::setSetting('setup_completed', '1', 'technical');
        $page = Page::create(['title' => 'Old', 'slug' => 'old-one', 'body' => 'x', 'status' => 'published']);
        $live = Page::create(['title' => 'Live', 'slug' => 'live-one', 'body' => 'x', 'status' => 'published']);
        $page->moveToTrash();
        $backup = BackupManager::create('manual');
        $before = hash_file('sha256', BackupManager::path($backup));
        $this->travel(60)->days();
        BackupManager::restore(BackupManager::path($backup));
        Cms::flushMemoryCache();
        $this->get('/live-one')->assertOk();
        $this->assertSame(30, $page->fresh()?->trashDaysLeft());
        $this->assertNull($live->fresh()->trashed_at);
        $this->assertSame($before, hash_file('sha256', BackupManager::path($backup)));
        $this->assertSame([], glob(dirname($this->dbFile).'/.restore-*'));
    }

    /** A picture with a red left half, saved with the note phones add. */
    private function photoTurned(int $turn, string $order = 'MM'): string
    {
        $image = imagecreatetruecolor(1200, 800);
        imagefilledrectangle($image, 0, 0, 1199, 799, imagecolorallocate($image, 0, 0, 255));
        imagefilledrectangle($image, 0, 0, 599, 799, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();
        [$short, $long] = $order === 'MM' ? ['n', 'N'] : ['v', 'V'];
        $exif = "Exif\0\0".$order.pack($short, 42).pack($long, 8).pack($short, 2)
            .pack($short.$short.$long.$long, 0x0100, 4, 1, 1200)
            .pack($short.$short.$long.$short.$short, 0x0112, 3, 1, $turn, 0).pack($long, 0);

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    public function test_copies_of_phone_photos_stand_upright(): void
    {
        if (! ImageVariants::supported()) {
            $this->markTestSkipped('This PHP has no WebP support.');
        }
        // Which side of the photo is red once it is turned the way the note says.
        $red = [1 => 'left', 2 => 'right', 3 => 'right', 4 => 'left', 5 => 'top', 6 => 'top', 7 => 'bottom', 8 => 'bottom'];
        $dir = public_path('uploads/turned-test');
        File::ensureDirectoryExists($dir);
        try {
            foreach ($red as $turn => $side) {
                File::put("{$dir}/p{$turn}.jpg", $this->photoTurned($turn, $turn % 2 ? 'MM' : 'II'));
                $this->assertSame($turn, ImageVariants::orientation("{$dir}/p{$turn}.jpg"));
                $media = Media::create(['filename' => "p{$turn}.jpg", 'original_name' => 'p.jpg', 'path' => "uploads/turned-test/p{$turn}.jpg", 'mime_type' => 'image/jpeg', 'size' => 1, 'width' => 1200, 'height' => 800]);
                $this->assertSame($turn >= 5 ? 1 : 2, ImageVariants::generate($media));
                $copy = imagecreatefromwebp("{$dir}/p{$turn}-480w.webp");
                [$w, $h] = [imagesx($copy), imagesy($copy)];
                $this->assertSame([480, $turn >= 5 ? 720 : 320], [$w, $h]);
                $spots = ['left' => [20, $h >> 1], 'right' => [$w - 20, $h >> 1], 'top' => [$w >> 1, 20], 'bottom' => [$w >> 1, $h - 20]];
                foreach ($spots as $name => [$x, $y]) {
                    $isRed = (imagecolorat($copy, $x, $y) >> 16 & 255) > 128;
                    if ($name === $side) {
                        $this->assertTrue($isRed, "{$turn} {$name}");
                    } elseif ([$name, $side] === ['right', 'left'] || [$name, $side] === ['left', 'right'] || [$name, $side] === ['top', 'bottom'] || [$name, $side] === ['bottom', 'top']) {
                        $this->assertFalse($isRed, "{$turn} {$name}");
                    }
                }
                $this->assertStringContainsString($turn >= 5 ? ' 800w' : ' 1200w', ImageVariants::attributes("/uploads/turned-test/p{$turn}.jpg"));
            }

            // Sites that already have wrong copies: the update removes only those.
            (require database_path('migrations/2026_12_30_000001_remove_sideways_photo_copies.php'))->up();
            $this->assertFileExists("{$dir}/p1-480w.webp");
            $this->assertSame([], glob("{$dir}/p[2-8]-*.webp"));

            // Cut off or made-up notes never stop an upload.
            $whole = $this->photoTurned(6);
            foreach ([2, 5, 12, 20, 28, 40, 50] as $length) {
                File::put($dir.'/cut.jpg', substr($whole, 0, $length));
                $this->assertContains(ImageVariants::orientation($dir.'/cut.jpg'), [1, 6]);
            }
            File::put($dir.'/cut.jpg', str_replace(pack('nN', 42, 8), pack('nN', 42, 0xFFFFFFFF), $whole));
            $this->assertSame(1, ImageVariants::orientation($dir.'/cut.jpg'));
            $this->assertSame(1, ImageVariants::orientation($dir.'/missing.jpg'));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_photos_in_articles_use_the_smaller_copies_and_keep_their_size(): void
    {
        $dir = public_path('uploads/text-test');
        File::ensureDirectoryExists($dir);
        try {
            foreach (['big' => 2000, 'mid' => 600, 'tiny' => 200] as $name => $width) {
                $image = imagecreatetruecolor($width, 100);
                imagejpeg($image, "{$dir}/{$name}.jpg");
                foreach (array_filter(ImageVariants::WIDTHS, fn ($w) => $w < $width) as $w) {
                    File::put("{$dir}/{$name}-{$w}w.webp", 'x');
                }
            }
            $img = fn (string $name, string $more = ''): string => '<img src="/uploads/text-test/'.$name.'.jpg" '.$more.'>';
            $body = '<p>'.$img('big', 'alt="A &quot;red&quot; > blue&#10;cup" class="cms-photo-small cms-photo-center" onerror="x()"').'</p>'
                .$img('big', 'class="cms-photo-medium"').$img('mid').$img('tiny').$img('missing')
                .'<img src="https://other.example/uploads/text-test/big.jpg"><img src="/uploads/../.env"><p>src="/uploads/text-test/big.jpg"</p>';

            $values = ['title' => 'Photos', 'slug' => 'photo-test', 'body' => $body, 'status' => 'published'];
            Post::query()->create($values + ['published_at' => now()->subDay()]);
            Page::query()->create($values);
            foreach (['/news/photo-test', '/photo-test'] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertStringContainsString('class="cms-photo-small cms-photo-center" srcset="/uploads/text-test/big-480w.webp 480w', $html);
                $this->assertStringContainsString('sizes="min(100vw, 320px)"', $html);
                $this->assertStringContainsString('sizes="min(100vw, 520px)"', $html);
                // Never wider than the photo itself, or browsers would stretch it.
                $this->assertStringContainsString('mid.jpg 600w" sizes="min(100vw, 600px)"', $html);
                $this->assertStringContainsString('<img src="/uploads/text-test/tiny.jpg">', $html);
                $this->assertStringContainsString('<img src="/uploads/text-test/missing.jpg">', $html);
                $this->assertStringContainsString('<img src="https://other.example/uploads/text-test/big.jpg">', $html);
                $this->assertStringContainsString('cms-assets/photos.css', $html);
                $this->assertStringNotContainsString('onerror', $html);
                $this->assertSame(3, substr_count($html, 'srcset="/uploads/text-test/'));
            }
            Post::query()->where('slug', 'photo-test')->update(['body' => '<p>No photos</p>']);
            $this->assertStringNotContainsString('photos.css', $this->get('/news/photo-test')->getContent());
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
