<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\Backup\OffsiteBackup;
use App\Support\Cms;
use App\Support\SettingsVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

/** Real PHP processes on one database file, which another save keeps busy when they all start. */
class SavesAtTheSameMomentTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/saves-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        touch($this->dir.'/site.sqlite');
        config(['database.connections.sqlite.database' => $this->dir.'/site.sqlite']);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Cms::flushMemoryCache();
        User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        Cms::setSetting('setup_completed', '1', 'technical');
        Cms::setSetting('whatsapp', '60123456789', 'contact');
        Cms::setSetting('shop_enable_whatsapp', '1', 'shop');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_every_kind_of_save_waits_for_its_turn(): void
    {
        $page = Page::create(['title' => 'Info', 'slug' => 'info', 'body' => 'Old', 'status' => 'published']);
        $post = Post::create(['title' => 'News', 'slug' => 'news-1', 'body' => 'Old', 'status' => 'draft']);
        $product = Product::create(['name' => 'Kopi', 'slug' => 'kopi', 'price_sen' => 100, 'stock_status' => 'in_stock', 'stock_qty' => 5, 'is_active' => true]);
        $order = Order::create(['order_number' => 'ORD-1', 'customer_name' => 'A', 'customer_phone' => '1', 'items_json' => [], 'total_sen' => 100, 'payment_method' => 'whatsapp', 'payment_status' => 'unpaid', 'order_status' => 'new']);

        $checkout = ['POST', url('/cms-shop/checkout'), ['customer_name' => 'Aina', 'customer_phone' => '0123456789', 'payment_method' => 'whatsapp', 'items' => [['product_id' => $product->id, 'qty' => 1]]]];
        $this->sendTogether([$checkout]); // so the next one finds a visitor who is already being counted

        $answers = $this->sendTogether([
            ['PUT', route('admin.settings.update'), $this->settings('03-1111')],
            ['PUT', route('admin.design.update'), ['footer_config_present' => '1', 'footer_description' => 'Mine', 'edit_version' => SettingsVersion::current(SettingsVersion::DESIGN)]],
            ['PUT', route('admin.pages.update', $page), ['title' => 'Info', 'body' => 'New', 'status' => 'published', 'edit_version' => $page->fresh()->editVersion()]],
            ['PUT', route('admin.posts.update', $post), ['title' => 'News', 'body' => 'New', 'status' => 'draft', 'edit_version' => $post->fresh()->editVersion()]],
            ['DELETE', route('admin.orders.destroy', $order), []],
            $checkout,
        ]);

        // The design version covers the site title and more, so a settings save at the same moment may count as a clash.
        $this->assertSame([302, [], null], $answers[0]);
        $this->assertContains($answers[1], [[302, [], null], [302, ['edit_version'], null]]);
        $this->assertSame(array_fill(0, 3, [302, [], null]), array_slice($answers, 2, 3));
        $this->assertSame([200, [], null], $answers[5]);
        $this->assertSame('03-1111', DB::table('settings')->where('key', 'phone')->value('value'));
        $this->assertSame(['New', 'New', 3], [$page->fresh()->body, $post->fresh()->body, $product->fresh()->stock_qty]);
        $this->assertNull($order->fresh());
    }

    public function test_trash_buttons_pressed_at_the_same_moment(): void
    {
        $make = fn (string $slug): Page => Page::create(['title' => 'Info', 'slug' => $slug, 'body' => 'x', 'status' => 'published']);
        $live = $make('live');
        $first = $make('info');
        $first->moveToTrash();
        $second = $make('info');
        $second->moveToTrash();
        $gone = $make('gone');
        $gone->moveToTrash();

        $answers = $this->sendTogether([
            ['DELETE', route('admin.pages.destroy', $live), []],
            ['DELETE', route('admin.pages.destroy', $live), []],
            ['PATCH', route('admin.pages.trash.put-back', $first->id), []],
            ['PATCH', route('admin.pages.trash.put-back', $second->id), []],
            ['PATCH', route('admin.pages.trash.put-back', $gone->id), []],
            ['DELETE', route('admin.pages.trash.destroy', $gone->id), []],
        ]);

        // The second click on "Move to Trash" may find the page already gone.
        $this->assertContains($answers[0][0], [302, 404]);
        $this->assertContains($answers[1][0], [302, 404]);
        $this->assertSame('live~'.$live->id, $live->fresh()->slug);
        // Two pages that had the same address both come back, each with its own.
        $this->assertSame([[302, [], null], [302, [], null]], [$answers[2], $answers[3]]);
        $this->assertEqualsCanonicalizing(['info', 'info-2'], [$first->fresh()->slug, $second->fresh()->slug]);
        // Of "Put back" and "Delete forever", one wins and the other is told the item is no longer there.
        $kept = $gone->fresh() !== null;
        $this->assertSame([302, $kept ? [] : ['trash'], null], $answers[4]);
        $this->assertSame([302, $kept ? ['trash'] : [], null], $answers[5]);
    }

    public function test_of_two_saves_from_the_same_page_one_is_kept_and_the_other_gets_the_warning(): void
    {
        $answers = $this->sendTogether([
            ['PUT', route('admin.settings.update'), $this->settings('03-1111')],
            ['PUT', route('admin.settings.update'), $this->settings('03-2222')],
        ]);

        $saved = DB::table('settings')->where('key', 'phone')->value('value') === '03-1111' ? 0 : 1;
        $this->assertSame([302, [], null], $answers[$saved]);
        $this->assertSame([302, ['edit_version'], null], $answers[1 - $saved]);
    }

    /** @return array<string, string> */
    private function settings(string $phone): array
    {
        return ['active_theme' => Cms::activeTheme(), 'site_locale' => 'en', 'site_title' => 'Kedai', 'phone' => $phone, 'edit_version' => SettingsVersion::current(SettingsVersion::SETTINGS)];
    }

    /**
     * @param  list<array{string, string, array<string, mixed>}>  $requests
     * @return list<array{int, list<string>, string|null}>
     */
    private function sendTogether(array $requests): array
    {
        $env = ['APP_KEY' => config('app.key'), 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->dir.'/site.sqlite', 'DB_URL' => '',
            'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'CMS_UPDATE_ALERTS' => 'false'] + getenv();
        $running = $all = [];
        $db = new PDO('sqlite:'.$this->dir.'/site.sqlite');
        try {
            foreach ($requests as $request) {
                $running[] = proc_open([PHP_BINARY, base_path('tests/scripts/send-request.php')], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path(), ['TEST_REQUEST' => json_encode($request)] + $env);
                $all[] = $pipes;
            }
            foreach ($all as $pipes) {
                $this->assertSame("ready\n", fgets($pipes[1]));
            }
            $db->exec('begin immediate');
            foreach ($all as $pipes) {
                fwrite($pipes[0], "go\n");
            }
            usleep(1_000_000);
            $db->exec('commit');

            return array_map(function (array $pipes): array {
                $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

                return json_decode($output, true) ?? $this->fail($output);
            }, $all);
        } finally {
            foreach ($running as $process) {
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    public function test_items_with_the_same_title_made_at_the_same_moment_get_their_own_address(): void
    {
        $page = ['POST', route('admin.pages.store'), ['title' => 'Hari Raya', 'status' => 'published']];
        $post = ['POST', route('admin.posts.store'), ['title' => 'Hari Raya', 'status' => 'draft']];
        $product = ['POST', route('admin.products.store'), ['name' => 'Hari Raya', 'price' => '5', 'stock_status' => 'in_stock']];
        $answers = $this->sendTogether([$page, $page, $post, $post, $product, $product, ['POST', route('admin.builder.create-page'), ['title' => 'Hari Raya']]]);

        $this->assertSame(array_fill(0, 7, [302, [], null]), $answers);
        $this->assertEqualsCanonicalizing(['hari-raya', 'hari-raya-2', 'hari-raya-3'], Page::query()->where('title', 'Hari Raya')->pluck('slug')->all());
        $this->assertEqualsCanonicalizing(['hari-raya', 'hari-raya-2'], Post::query()->pluck('slug')->all());
        $this->assertEqualsCanonicalizing(['hari-raya', 'hari-raya-2'], Product::query()->pluck('slug')->all());
    }

    public function test_the_recovery_code_on_the_page_is_the_one_in_use(): void
    {
        $show = fn (array $more = []): array => ['POST', route('admin.system.offsite.code'), ['current_password' => 'password', ...$more], '/id="recovery-code"[^>]*>([^<]+)</'];
        $first = $this->sendTogether([$show(), $show(), $show()]);
        Cms::flushMemoryCache();
        $code = OffsiteBackup::code();
        $this->assertNotNull($code);
        $this->assertSame(array_fill(0, 3, [200, [], $code]), $first);

        $new = ['new_code' => '1', 'code_version' => OffsiteBackup::codeVersion()];
        $second = $this->sendTogether([$show($new), $show($new), $show($new)]);
        Cms::flushMemoryCache();
        $this->assertNotSame($code, OffsiteBackup::code());
        $this->assertSame(array_fill(0, 3, [200, [], OffsiteBackup::code()]), $second);
    }

    public function test_guesses_at_the_same_moment_do_not_get_past_the_login_limit(): void
    {
        $email = User::query()->value('email');
        $wrong = ['POST', route('login.attempt'), ['email' => $email, 'password' => 'wrong']];
        $this->sendTogether([$wrong, $wrong, $wrong]);
        $this->sendTogether(array_fill(0, 6, $wrong));

        // Five were checked, and the rest were refused without looking at the password.
        $this->assertSame(5, DB::table('security_logs')->whereIn('event', ['login_failed', 'login_locked'])->count());
        $right = ['POST', route('login.attempt'), ['email' => $email, 'password' => 'password']];
        $this->assertSame([[302, ['email'], null]], $this->sendTogether([$right]));
    }
}
