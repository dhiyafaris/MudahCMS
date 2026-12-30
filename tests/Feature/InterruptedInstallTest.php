<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Cms;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A host that stops the first visit part-way. Uses a database file of its own, empty at the start. */
class InterruptedInstallTest extends TestCase
{
    private const LAST = '2026_12_27_000001_add_trash_to_pages_posts_and_products';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/install-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config(['database.connections.sqlite.database' => $this->dir.'/site.sqlite', 'cms.install_lock_path' => $this->dir.'/installed.lock']);
        DB::purge('sqlite');
        Cms::flushMemoryCache();
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_a_first_install_that_was_cut_off_is_finished_or_explained(): void
    {
        $this->get('/install')->assertOk();
        $all = DB::table('migrations')->count();
        $this->assertGreaterThan(10, $all);

        // The main tables are there, a later step is not.
        DB::table('migrations')->where('migration', self::LAST)->delete();
        foreach (['pages', 'posts', 'products'] as $name) {
            foreach (Schema::getIndexes($name) as $index) {
                if (in_array('trashed_at', $index['columns'], true)) {
                    Schema::table($name, fn (Blueprint $table) => $table->dropIndex($index['name']));
                }
            }
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('trashed_at'));
        }
        $this->get('/install')->assertOk();
        $this->assertSame($all, DB::table('migrations')->count());
        $this->assertTrue(Schema::hasColumn('pages', 'trashed_at'));

        // Stopped in the middle of a step by an older version: that can't be repaired, so it says what to do.
        DB::table('migrations')->where('migration', 'like', '%create_users_table')->delete();
        $this->get('/install')->assertStatus(503)->assertSee(__('cms.install.req_database'));
        $this->post('/install', ['site_title' => 'Kedai'])->assertStatus(503);
        $this->assertSame(0, User::query()->count());

        // Nothing is touched once a site is set up.
        File::put($this->dir.'/installed.lock', '1');
        $this->get('/install')->assertNotFound();
        $this->assertSame($all - 1, DB::table('migrations')->count());
    }
}
