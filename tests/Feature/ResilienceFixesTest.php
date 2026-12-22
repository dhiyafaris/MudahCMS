<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Cms;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/** Uses its own database file: backups and restores need a real one. */
class ResilienceFixesTest extends TestCase
{
    private string $dbFile;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dbFile = storage_path('framework/testing/resilience-'.uniqid().'.sqlite');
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

    private function product(): Product
    {
        Cms::setSetting('whatsapp', '60123456789', 'contact');
        Cms::setSetting('module_shop', '1', 'modules');

        return Product::create(['name' => 'Kopi', 'slug' => 'kopi-r', 'price_sen' => 1000, 'stock_qty' => 10, 'stock_status' => 'in_stock', 'is_active' => true]);
    }

    /** @return array<string, mixed> */
    private function cart(Product $product, ?string $key): array
    {
        return array_filter([
            'customer_name' => 'Aina', 'customer_phone' => '0123456789', 'payment_method' => 'whatsapp',
            'checkout_key' => $key, 'items' => [['product_id' => $product->id, 'qty' => 2]],
        ]);
    }

    public function test_the_same_order_sent_twice_is_one_order(): void
    {
        $product = $this->product();
        $before = Order::count();
        $first = $this->postJson('/cms-shop/checkout', $this->cart($product, str_repeat('a', 32)))->assertOk();
        $hash = Order::where('order_number', $first->json('order_number'))->value('status_token_hash');

        $this->postJson('/cms-shop/checkout', $this->cart($product, str_repeat('a', 32)))
            ->assertOk()->assertJsonPath('order_number', $first->json('order_number'));

        $this->assertSame($before + 1, Order::count());
        $this->assertSame(8, $product->refresh()->stock_qty);
        // The status link the buyer already has keeps working.
        $this->assertSame($hash, Order::where('order_number', $first->json('order_number'))->value('status_token_hash'));

        $this->postJson('/cms-shop/checkout', $this->cart($product, str_repeat('b', 32)))->assertOk();
        // Themes with their own cart send no key: they work as before.
        $this->postJson('/cms-shop/checkout', $this->cart($product, null))->assertOk();
        $this->assertSame($before + 3, Order::count());
    }

    public function test_a_cancelled_order_sent_again_is_a_new_order(): void
    {
        $product = $this->product();
        $key = str_repeat('d', 32);
        $before = Order::count();
        $first = $this->postJson(route('cms.shop.checkout'), $this->cart($product, $key))->assertOk()->json('order_number');
        Order::where('order_number', $first)->update(['order_status' => Order::STATUS_CANCELLED]);

        $second = $this->postJson(route('cms.shop.checkout'), $this->cart($product, $key))->assertOk()->json('order_number');
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $this->postJson(route('cms.shop.checkout'), $this->cart($product, $key))->assertOk()->json('order_number'));
        $this->assertSame($before + 2, Order::count());
    }

    public function test_a_problem_after_the_order_is_saved_is_not_shown_as_a_failed_order(): void
    {
        $product = $this->product();
        Order::updating(fn () => throw new RuntimeException('the status link could not be saved'));

        $this->postJson('/cms-shop/checkout', $this->cart($product, str_repeat('c', 32)))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('status_url', null);
    }

    public function test_the_request_limiter_counts_again_when_sqlite_is_busy(): void
    {
        $failures = 2;
        DB::listen(function ($query) use (&$failures) {
            if ($failures > 0 && str_starts_with($query->sql, 'update "cache"')) {
                $failures--;
                throw new QueryException('sqlite', $query->sql, [], new PDOException('database is locked'));
            }
        });
        config(['cache.limiter' => 'database']);
        app()->forgetInstance(RateLimiter::class);
        $limiter = app(RateLimiter::class);

        $this->assertSame(1, $limiter->hit('busy-test'));
        $this->assertSame(2, $limiter->hit('busy-test'));
        $this->assertSame(0, $failures);
    }

    public function test_a_failed_restore_puts_the_site_back(): void
    {
        Cms::setSetting('site_title', 'Before', 'general');
        $name = BackupManager::create('manual');
        // A backup whose database update cannot run: the table is there, its migration is not noted.
        $pdo = new PDO('sqlite:'.BackupManager::path($name));
        $pdo->exec("DELETE FROM migrations WHERE migration LIKE '%create_orders_table'");
        $pdo = null;
        Cms::setSetting('site_title', 'Live now', 'general');

        $this->actingAs($this->admin)
            ->post(route('admin.system.backups.restore'), ['saved_backup' => $name, 'current_password' => 'password'])
            ->assertSessionHasErrors(['restore' => __('cms.system.restore_undone')]);

        Cms::flushMemoryCache();
        $this->assertSame('Live now', Cms::setting('site_title'));
    }

    public function test_the_oldest_safety_copy_can_be_restored(): void
    {
        Cms::setSetting('site_title', 'Oldest', 'general');
        $oldest = BackupManager::create('safety');
        touch((string) BackupManager::path($oldest), time() - 9000);
        for ($i = 1; $i < BackupManager::KEEP_SAFETY; $i++) {
            BackupManager::create('safety');
        }
        Cms::setSetting('site_title', 'Live now', 'general');

        $this->actingAs($this->admin)
            ->post(route('admin.system.backups.restore'), ['saved_backup' => $oldest, 'current_password' => 'password'])
            ->assertSessionHasNoErrors();

        Cms::flushMemoryCache();
        $this->assertSame('Oldest', Cms::setting('site_title'));
        $this->assertNotNull(BackupManager::path($oldest));

        // The next backup trims it as usual.
        BackupManager::create('safety');
        $this->assertCount(BackupManager::KEEP_SAFETY, BackupManager::list());
    }

    public function test_half_a_backup_is_thrown_away_and_the_failure_is_shown(): void
    {
        Cms::setSetting('backup_auto', '1', 'technical');
        BackupManager::create('manual');
        File::partialMock()->shouldReceive('copy')->andReturnUsing(function ($from, $to) {
            file_put_contents($to, substr((string) file_get_contents($from), 0, 30000));

            return true;
        });

        // VACUUM is refused inside a transaction, so the copy is used, and it stops half-way.
        DB::beginTransaction();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        DB::commit();

        $this->assertSame(['manual'], array_column(BackupManager::list(), 'kind'));
        $this->assertSame([], glob(BackupManager::directory().'/*.part'));
        $warning = strtok(__('cms.system.auto_failed'), '(');
        $this->get(route('admin.system.index'))->assertSee($warning);

        BackupManager::create('manual');
        $this->get(route('admin.system.index'))->assertDontSee($warning);
    }
}
