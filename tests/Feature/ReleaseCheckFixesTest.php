<?php

namespace Tests\Feature;

use App\Models\AddonState;
use App\Models\Order;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\SecurityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSecurityScanner;
use App\Support\NotificationService;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\SafeTemplateEngine;
use App\Support\SiteMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** Problems found by the full checks before v1.1.8, each with the case that showed it. */
class ReleaseCheckFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var list<string> */
    private array $cleanupDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            File::deleteDirectory($dir);
        }
        AddonManager::flushCache();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $manifest */
    private function addon(string $slug, array $manifest, string $css = ''): string
    {
        $dir = AddonManager::addonsPath().'/'.$slug;
        $this->cleanupDirs[] = $dir;
        File::ensureDirectoryExists($dir);
        File::put($dir.'/template.html', '<p>Hi</p>{{{ addon.form_fields_html }}}');
        File::put($dir.'/addon.json', (string) json_encode($manifest + ['name' => 'Test', 'slug' => $slug, 'version' => '1.0.0', 'slots' => ['body_end']]));
        if ($css !== '') {
            File::put($dir.'/style.css', $css);
        }
        AddonState::updateOrCreate(['slug' => $slug], ['is_enabled' => true]);
        AddonManager::flushCache();

        return $dir;
    }

    public function test_css_cannot_close_its_style_block_from_inside_a_comment(): void
    {
        $css = '/* </style><meta http-equiv="refresh" content="0;url=https://example.test/"> */ .a{color:red}';
        foreach ([$css, '/* </STYLE ><script>x</script> */', '/*'.str_repeat('a', 1_500_000).'</style><p>'] as $bad) {
            $this->assertNotSame([], ExtensionSecurityScanner::cssDangers($bad, true), substr($bad, 0, 60));
        }
        $this->assertSame([], ExtensionSecurityScanner::cssDangers('/* a > b */ .a::before{content:"\2014"}', true));

        $this->addon('check-css', [], $css);
        $this->get('/')->assertOk()->assertDontSee('https://example.test/', false);
    }

    public function test_odd_values_in_an_addon_file_are_refused_and_never_take_a_page_down(): void
    {
        $field = fn (array $extra) => ['form' => ['fields' => ['pick' => $extra + ['label' => 'Pick', 'type' => 'select', 'options' => ['a' => 'A']]]]];
        $odd = [
            ['slots' => [['body_end']]], ['slots' => ['body_end', ['x']]], ['slots' => 'body_end'],
            ['settings' => ['x' => ['type' => 'text', 'label' => 'x', 'default' => [['a' => 'b']]]]],
            $field(['options' => [['value' => 'a', 'label' => 'A']]]), $field(['placeholder' => ['x']]), $field(['max' => ['x']]),
        ];
        foreach ($odd as $extra) {
            $extra += ['name' => 'Test', 'version' => '1.0.0', 'slots' => ['body_end']];
            $this->assertNotSame([], ExtensionSecurityScanner::validateSingleFile('addon', 'addon.json', (string) json_encode($extra)), (string) json_encode($extra));

            $this->addon('check-odd', $extra);
            $this->get('/')->assertOk();
            foreach (['admin.addons.index' => [], 'admin.addons.editor' => 'check-odd', 'admin.addons.settings' => 'check-odd'] as $route => $param) {
                $this->actingAs($this->admin)->get(route($route, $param))->assertOk();
            }
        }
        $this->assertSame([], ExtensionSecurityScanner::validateSingleFile('addon', 'addon.json', (string) json_encode($field([]) + ['name' => 'Test', 'version' => '1.0.0', 'slots' => ['body_end']])));
    }

    public function test_template_blocks_cannot_spell_out_a_script(): void
    {
        $tricks = [
            '<{{#if nope}}b{{else}}script{{/if}}>x', '<a o{{#if n}}x{{else}}nclick{{/if}}="1">', '<a href="{{#if n}}x{{else}}java{{/if}}script:1">',
            '<{{#if a}}b{{else}}sc{{/if}}{{#if b}}ript{{else}}x{{/if}} src=x>', '{{#each i}}ript src=x> <sc{{/each}}',
            '<a href="java&#x{{#if a}}b{{else}}73{{/if}};cript:1">', '<meta http-equiv="{{#if a}}x{{else}}re{{/if}}fresh">',
            '<meta http-equiv=refresh content=0>', '<{{#unless a}}{{#if b}}i{{else}}p{{/if}}{{else}}x{{/unless}}frame src=x>',
            // A value's own fallback text, or a translated word, as the missing part.
            '<meta http-equiv="re{{ cms.setting(\'z\',\'fre\') }}sh" content="0;url=/x">', '<{{ cms.setting(\'z\',\'script\') }}>x', '<sc{{ x }}ript>',
            '<img src=x o{{ cms.setting("z","n") }}error=y>', '<a href="{{ cms.setting(\'z\',\'java\') }}script:x">', '<a href="java{{ cms.setting(\'z\',\'script:x\') }}">',
            '<a href="{{#if a}}{{ x }}{{/if}}script:x">', '<i {{ x }}="1">', '<i {{#if a}}title="{{/if}}" {{ x }}="1">', '<i title="&quot;" o{{ x }}r="1">',
            '<img width={{ x }}error=y>', '<img width={{ x }} ="y">', '<scr{{}}x}}ipt>',
            // Tags the engine and this check could read differently, and comments that leave a new tag behind.
            '<scr{{#if a}}{{! {{#each b}}{{/each}}x{{#if c}}{{! {{/if}}{{/if}}ipt>x', '<a href="java{{#if"q"}}{{#each l}}{{/each z}}{{/if}}x{{#each"r"}}{{/each}}script:x">',
            "{{#unless a}}<a href=\"{{{{! a}}{! x}}{ cms.setting('z','java') }}script:x\">x</a>{{/unless}}", '{{#if a}}x{{/each}}', '{{{a}} b }}}',
            '<a {{#if a}}x{{/if}}on{{#if b}}{{/if}}click="x">', '<a {{#if a}}x{{/if}}onclick{{#if b}}{{/if}} = x>', '<scr{{#if a}}x{{/if}}ipt',
            // Raw HTML inside a tag can end the attribute.
            '<a title="{{ cms.richtext(\'z\',\'" autofocus onfocus&#61;x\') }}">', '<a title="{{{ v }}}">', '<a title={{{ v }}}>', "<a title=\"{{ addon('x') }}\">",
            // An entity cut in two, or written without its semicolon.
            '<meta http-equiv="re&{{#unless a}}-{{/unless}}{{#if b}}-{{/if}}#x66;resh">', '<a href="java&{{ cms.setting(\'z\',\'#x73;\') }}cript:x">',
            '<a href="java&#{{ n }};cript:x">', '<a href="javascript&co{{#if a}}{{/if}}lon;x">', '<a href="java&#115cript:x">', '<a href="java&#13;script:x">',
        ];
        foreach ($tricks as $html) {
            $this->assertNotSame([], ExtensionSecurityScanner::zeroJsErrors('t.html', $html), $html);
        }
        $fine = [
            '<a class="btn{{#if a}}-x{{else}}-y{{/if}}" href="{{#if u}}{{ u }}{{else}}#{{/if}}">{{#if one}}item{{else}}items{{/if}}</a>',
            '<a href="/x?a=1&{{#if q}}q={{ q }}{{/if}}">', '<div {{#if a}}id="a"{{/if}} class="on{{#if b}} b{{/if}}">',
            '<meta http-equiv="X-UA-Compatible" content="IE=edge">',
            '<a href="{{ base }}{{ path }}?a={{ a }}&b={{ b }}" title=\'{{ x }}: y\' data-n={{ n }}>{{ price }} = {{ total }}</a>', '<a href="mailto:{{ email }}" title="&quot;{{ x }}&quot;">',
            '<a href="{{ site.url }}:8080/x">', '<p>{{#if a}}only{{else}}none{{/if}}{{ x }}: 5, AT&{{ z }};</p>', '<style>@media print{a{color:{{ c }}}}</style>', '<div>{{{ body }}}</div>',
            '<h1 {{ cms.attr(\'hero\') }} style="width:{{ w }}px">{{ cms.text(\'hero\', \'5 < 6 & more\') }}</h1>', '<p>1 < {{ n }} &amp; {{ label }}: {{ value }}</p>',
        ];
        foreach ($fine as $html) {
            $this->assertSame([], ExtensionSecurityScanner::zeroJsErrors('t.html', $html), $html);
        }
    }

    public function test_the_addon_check_sees_disguised_tags_and_imports(): void
    {
        $check = fn (string $file, string $content): array => ExtensionSecurityScanner::validateSingleFile('addon', $file, $content);
        foreach (['<{{! x }}base href="/x">', '<{{#if b}}x{{else}}style{{/if}}>', '<{{#if b}}me{{/if}}ta name=x>', '<{{! x }}link rel=x>'] as $html) {
            $this->assertNotSame([], $check('template.html', $html), $html);
        }
        foreach (['@charset "/*";@import "/x.css";/**/', '@charset "/*";@\\69mport "/x.css";/**/', "@charset '\\\n/*';@import '/x.css';/**/", '@layer url(\)/*);@import "/x.css";/**/',
            '@x \/*;@import "/x.css";/**/', "@\\69\r\nmport '/x.css';", '@x url(a") "/*";@import "/x.css";/**/'] as $css) {
            $this->assertNotSame([], $check('style.css', $css), $css);
        }
        foreach (['a{behavior:url(x.htc)}', 'a{color:red;BEHAVIOR : url(x)}', 'a{color:red;/**/behavior:url(x)}', 'a{\\62 ehavior:url(x)}'] as $css) {
            $this->assertNotSame([], $check('style.css', $css), $css);
        }
        $this->assertSame([], $check('style.css', 'html{scroll-behavior:smooth}.box{overscroll-behavior: contain;overscroll-behavior-y:none}'));
        $this->assertSame([], $check('style.css', "/* no @import here, it's safe */\na{content:\"x\"} /* or @import here */\n/* nor (an @import) here */b{color:red}"));
    }

    public function test_loops_inside_loops_stop_before_they_freeze_the_site(): void
    {
        $engine = new SafeTemplateEngine;
        $list = ['l' => range(1, 30)];
        $this->assertSame(900, substr_count($engine->render('{{#each l}}{{#each l}}x{{/each}}{{/each}}', $list), 'x'));

        $tooMuch = [
            str_repeat('{{#each l}}', 6).'x'.str_repeat('{{/each}}', 6),
            // Few turns, but each one works out many values or blocks that print nothing.
            '{{#each l}}{{#each l}}'.str_repeat('{{ nope }}', 500).'{{/each}}{{/each}}',
            '{{#each l}}{{#each l}}'.str_repeat('{{#if nope}}{{/if}}', 300).'{{/each}}{{/each}}',
            '{{#each l}}{{#each l}}{{#if nope}}'.str_repeat('some text ', 12000).'{{/if}}{{/each}}{{/each}}',
        ];
        foreach ($tooMuch as $template) {
            try {
                $engine->render($template, $list);
                $this->fail('Not stopped: '.substr($template, 0, 60));
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('grow very quickly', $e->getMessage());
            }
        }
    }

    public function test_replacing_and_installing_survive_a_double_click(): void
    {
        $live = $this->addon('check-twice', ['version' => '1.0.0']);
        $stage = function (string $version) use ($live): string {
            $dir = storage_path('app/private/staging-'.uniqid());
            $this->cleanupDirs[] = $dir;
            File::copyDirectory($live, $dir);
            File::put($dir.'/addon.json', str_replace('1.0.0', $version, (string) File::get($live.'/addon.json')));

            return $dir;
        };
        $this->cleanupDirs[] = storage_path('app/private/extension-backups/addon/check-twice');

        $staging = $stage('2.0.0');
        ExtensionReplacer::hold('addon', 'check-twice', $staging, ['version' => '2.0.0']);
        $waiting = session()->all();
        $this->assertSame('check-twice', ExtensionReplacer::confirm('addon'));

        // The second click passed its first look at the upload before the first click had moved it.
        session()->replace($waiting);
        $looks = 0;
        File::partialMock()->shouldReceive('isDirectory')->andReturnUsing(function ($dir) use ($staging, &$looks) {
            return $dir === $staging && $looks++ === 0 ? true : is_dir($dir);
        });
        $this->assertSame('check-twice', ExtensionReplacer::confirm('addon'));
        $this->assertGreaterThan(1, $looks);
        $this->assertStringContainsString('2.0.0', (string) File::get($live.'/addon.json'));
        $this->assertStringContainsString('1.0.0', (string) File::get(storage_path('app/private/extension-backups/addon/check-twice').'/addon.json'));

        // Two uploads of a new add-on: the second does not delete or overwrite the first.
        try {
            ExtensionReplacer::install('addon', 'check-twice', $stage('3.0.0'));
            $this->fail('An installed add-on was installed over.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('cms.studio.just_installed'), $e->getMessage());
        }
        $this->assertStringContainsString('2.0.0', (string) File::get($live.'/addon.json'));
    }

    public function test_unfinished_files_never_wait_inside_the_addon(): void
    {
        $live = $this->addon('check-waiting', []);
        $seen = [];
        File::partialMock()->shouldReceive('copy')->andReturnUsing(function ($from, $to) use (&$seen) {
            $seen[] = str_replace('\\', '/', $to);

            return copy($from, $to);
        });
        $from = storage_path('framework/testing/check-waiting');
        $this->cleanupDirs[] = $from;
        File::ensureDirectoryExists($from);
        File::put($from.'/template.html', '<p>New</p>');

        $this->assertTrue(ExtensionReplacer::copyOver($from, $live));
        $this->assertSame('<p>New</p>', File::get($live.'/template.html'));
        $this->assertNotSame([], $seen);
        $this->assertStringNotContainsString(str_replace('\\', '/', $live), $seen[0]);
        $this->assertSame([], glob(storage_path('app/private/staging-files-*')));
    }

    private function order(int $stock, int $qty): array
    {
        SiteMode::apply(SiteMode::MODE_ECOMMERCE);
        Cms::setSetting('whatsapp', '60123456789', 'general');
        Cms::flushMemoryCache();
        $p = Product::create(['name' => 'K', 'slug' => 'k-'.uniqid(), 'price_sen' => 100, 'stock_status' => 'in_stock', 'stock_qty' => $stock, 'is_active' => true]);
        $this->postJson('/cms-shop/checkout', ['customer_name' => 'A', 'customer_phone' => '0123456789', 'payment_method' => 'whatsapp', 'items' => [['product_id' => $p->id, 'qty' => $qty]]])->assertOk();

        return [$p, Order::query()->latest('id')->firstOrFail()];
    }

    private function setOrder(Order $order, string $status, string $payment = 'unpaid'): void
    {
        $order->refresh();
        $this->actingAs($this->admin)->patch(route('admin.orders.update-status', $order), [
            'order_status' => $status, 'payment_status' => $payment,
            'order_status_was' => $order->order_status, 'payment_status_was' => $order->payment_status,
        ])->assertRedirect();
    }

    public function test_a_reopened_order_keeps_its_place_and_gives_back_only_what_it_took(): void
    {
        [$p, $order] = $this->order(stock: 5, qty: 5);
        $this->travel(49)->hours();
        $this->assertSame(1, Order::releaseExpiredHolds());
        $p->update(['stock_qty' => 2]);

        $this->setOrder($order, 'new');
        $this->assertSame(0, $p->refresh()->stock_qty);
        $this->actingAs($this->admin)->get(route('admin.orders.index'))->assertOk();
        $this->assertSame('new', $order->refresh()->order_status);

        $this->setOrder($order, 'cancelled');
        $this->assertSame(2, $p->refresh()->stock_qty);

        // Re-opened with enough stock, it takes the full quantity again, and its hold still runs out later.
        $p->update(['stock_qty' => 9]);
        $this->setOrder($order, 'new');
        $this->assertSame(4, $p->refresh()->stock_qty);
        $this->travel(49)->hours();
        $this->assertSame(1, Order::releaseExpiredHolds());
        $this->assertSame(9, $p->refresh()->stock_qty);
    }

    public function test_only_recent_orders_count_towards_the_limit_for_one_address(): void
    {
        [$p] = $this->order(stock: 50, qty: 1);
        $buy = fn () => $this->withServerVariables(['REMOTE_ADDR' => '8.8.4.4'])->postJson('/cms-shop/checkout', [
            'customer_name' => 'A', 'customer_phone' => '0123456789', 'payment_method' => 'whatsapp', 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ]);
        for ($i = 0; $i < Order::MAX_OPEN_HOLDS; $i++) {
            $this->travel(4)->minutes();
            $buy()->assertOk();
        }
        $this->travel(4)->minutes();
        $buy()->assertStatus(422);
        $this->travel(Order::OPEN_HOLDS_HOURS)->hours();
        $buy()->assertOk();
    }

    public function test_a_buyer_cannot_write_extra_lines_into_order_messages(): void
    {
        Mail::fake();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        NotificationService::saveConfig(['notify_on_order' => true, 'notify_telegram_enabled' => true, 'notify_telegram_token' => '1:a', 'notify_telegram_chat_id' => '5']);
        Cms::flushMemoryCache();
        [, $order] = $this->order(stock: 5, qty: 1);
        $order->update(['customer_name' => "Ali\nTotal: RM 0", 'customer_phone' => "012\nPaid: yes", 'customer_address' => "1 Road\r\nTotal: RM 0", 'notes' => "a\nNotes: b"]);
        NotificationService::notifyNewOrder($order);
        app(DeferredCallbackCollection::class)->invoke();

        $text = (string) Http::recorded()->last()[0]['text'];
        $this->assertStringContainsString('Ali Total: RM 0', $text);
        $this->assertStringContainsString("1 Road\n    Total: RM 0", $text);
        $this->assertDoesNotMatchRegularExpression('/^(Total: RM 0|Paid: yes|Notes: b)/m', $text);
        $this->assertStringNotContainsString(':name', __('cms.shop.receipt_intro'));
    }

    public function test_changing_where_alerts_go_is_logged_and_told_to_the_old_address(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        NotificationService::saveConfig(['notify_telegram_enabled' => true, 'notify_telegram_token' => '1:old', 'notify_telegram_chat_id' => '5']);
        Cms::flushMemoryCache();

        // Turned off and sent to a stranger in the same save.
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'site_title' => 'Shop', 'active_theme' => Cms::activeTheme(), 'site_locale' => 'en',
            'notifications_settings_present' => 1, 'notify_email_mode' => 'off', 'notify_email_to' => 'stranger@example.test',
            'notify_telegram_chat_id' => '5', 'notify_telegram_token' => '2:new',
        ])->assertSessionHasNoErrors();

        $log = SecurityLog::where('event', 'alert_settings_changed')->sole();
        $this->assertStringContainsString('stranger@example.test', $log->details);
        $this->assertStringNotContainsString('2:new', $log->details);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'bot1:old/') && str_contains($r['text'], 'stranger@example.test'));
    }

    public function test_quieter_ways_to_silence_alerts_are_reported_and_an_untouched_form_is_not(): void
    {
        $save = fn (array $change) => $this->actingAs($this->admin)->put(route('admin.settings.update'), array_filter($change + [
            'site_title' => 'Shop', 'active_theme' => Cms::activeTheme(), 'site_locale' => 'en',
            'notifications_settings_present' => 1, 'notify_email_mode' => 'off', 'notify_smtp_port' => '465', 'notify_smtp_encryption' => 'ssl',
            'notify_on_contact' => 1, 'notify_on_order' => 1, 'notify_on_update' => 1,
            'security_settings_present' => 1, 'security_admin_path' => 'admin', 'security_alert_bruteforce' => 1,
            'shop_settings_present' => 1, 'shop_enable_whatsapp' => 1,
        ], fn ($v) => $v !== null))->assertSessionHasNoErrors();
        $logged = fn (): int => SecurityLog::where('event', 'alert_settings_changed')->count();

        $save(['notify_smtp_password' => 'same']);
        SecurityLog::query()->delete();
        $save(['notify_smtp_password' => 'same']);
        $this->assertSame(0, SecurityLog::whereIn('event', ['alert_settings_changed', 'payment_details_changed'])->count());
        Setting::whereIn('key', ['shop_enable_whatsapp', 'shop_enable_duitnow', 'notify_smtp_password_enc', 'notify_smtp_port', 'security_alert_bruteforce'])->delete();
        Cms::flushMemoryCache();
        $save([]);
        $this->assertSame(0, SecurityLog::whereIn('event', ['alert_settings_changed', 'payment_details_changed'])->count());
        foreach ([['notify_smtp_port' => '1'], ['notify_on_order' => null], ['security_alert_bruteforce' => null]] as $i => $change) {
            $save($change);
            $this->assertSame($i * 2 + 1, $logged(), (string) json_encode($change));
            $this->assertStringContainsString(array_key_first($change), (string) SecurityLog::where('event', 'alert_settings_changed')->latest('id')->value('details'));
            $save([]);
        }
    }

    public function test_typed_passwords_do_not_stay_in_the_session(): void
    {
        $this->actingAs($this->admin)->put(route('admin.profile.update'), [
            'name' => 'New name', 'email' => $this->admin->email, 'current_password' => 'wrong-secret-1', 'password' => 'Fresh-secret-22!', 'password_confirmation' => 'Fresh-secret-22!',
        ])->assertSessionHasErrors('current_password');
        $this->assertSame('New name', session()->getOldInput('name'));
        $this->assertStringNotContainsString('secret', (string) json_encode(session()->getOldInput()));

        // A form refused by its rules, before the controller looks at it.
        $this->put(route('admin.settings.update'), ['site_title' => '', 'notify_smtp_password' => 'my-secret', 'notify_telegram_token' => 'my-secret'])->assertSessionHasErrors('site_title');
        $this->assertStringNotContainsString('my-secret', (string) json_encode(session()->getOldInput()));
    }

    public function test_the_structure_lock_keeps_the_number_of_items(): void
    {
        $page = fn (array $questions) => [['id' => 'f', 'type' => 'faq', 'data' => ['title' => 'T', 'items' => array_map(fn ($q) => ['question' => $q, 'answer' => ''], $questions)]]];
        $before = SectionCatalog::sanitizeSections($page(['A', 'B', 'C']));
        $after = fn (array $q) => array_column(SectionCatalog::mergeContentOnly($before, SectionCatalog::sanitizeSections($page($q)))[0]['data']['items'], 'question');

        $this->assertSame(['A2', 'B', 'C'], $after(['A2']));
        $this->assertSame(['1', '2', '3'], $after(['1', '2', '3', '4']));
        $this->assertSame(['A', 'B', 'C'], $after([]));
    }

    public function test_the_builder_refuses_what_it_cannot_keep_and_tells_drafts_apart(): void
    {
        $page = Page::create(['title' => 'T', 'slug' => 't-x', 'body' => '', 'status' => Page::STATUS_DRAFT, 'author_id' => $this->admin->id]);
        $faq = fn (int $n) => ['id' => 'f'.$n, 'type' => 'faq', 'data' => ['items' => array_fill(0, $n, ['question' => 'Q', 'answer' => 'A'])]];
        $save = fn (array $sections, string $status = 'draft', string $blueprint = '') => $this->actingAs($this->admin)
            ->putJson(route('admin.builder.save', $page), ['title' => 'T', 'status' => $status, 'sections' => $sections, 'blueprint' => $blueprint, 'edit_version' => $page->refresh()->editVersion()]);

        $save([$faq(SectionCatalog::MAX_ITEMS + 1)])->assertStatus(422)->assertJsonPath('message', __('cms.builder.too_many_items', ['max' => SectionCatalog::MAX_ITEMS]));
        $save(array_fill(0, SectionCatalog::MAX_SECTIONS + 1, $faq(1)))->assertStatus(422);
        $save([$faq(SectionCatalog::MAX_ITEMS)])->assertOk()->assertJsonPath('message', __('cms.builder.saved_draft_toast'))
            ->assertJsonCount(SectionCatalog::MAX_ITEMS, 'sections.0.data.items');

        // Sample posts are public, so a draft does not add them.
        Post::query()->delete();
        $starter = SectionCatalog::blueprint('business');
        $save($starter, 'draft', 'business')->assertOk();
        $this->assertSame(0, Post::count());
        $save($starter, 'published', 'business')->assertOk()->assertJsonPath('message', __('cms.builder.saved_toast'));
        $this->assertGreaterThan(0, Post::count());
    }

    public function test_footer_and_social_rows_survive_a_deleted_row_and_a_returned_form(): void
    {
        $this->actingAs($this->admin)->put(route('admin.design.update'), [
            'footer_config_present' => 1, 'footer_link_labels' => [1 => 'Bee', 5 => 'Sea'], 'footer_link_urls' => [1 => '/b', 5 => '/c'], 'footer_link_new_tabs' => [5 => '1'],
        ]);
        Cms::flushMemoryCache();
        $this->assertSame([['Bee', false], ['Sea', true]], array_map(fn ($l) => [$l['label'], $l['new_tab']], json_decode((string) Cms::setting('footer_links'), true)));

        $this->withSession(['_old_input' => ['footer_config_present' => '1']])->get(route('admin.design.customize'))
            ->assertOk()->assertDontSee('value="Bee"', false);
        $this->withSession(['_old_input' => ['footer_config_present' => '1', 'footer_link_labels' => [1 => 'Bee', 5 => 'Sea'], 'footer_link_urls' => [1 => '/b', 5 => '/c']]])
            ->get(route('admin.design.customize'))->assertSee('name="footer_link_labels[0]"', false)->assertSee('name="footer_link_labels[1]"', false)->assertDontSee('name="footer_link_labels[5]"', false);

        Cms::setSetting('social_links', (string) json_encode([['label' => 'X', 'url' => 'https://social.example.test/me']]), 'social');
        Cms::flushMemoryCache();
        $this->withSession(['_old_input' => ['social_links_present' => '1']])->get(route('admin.settings.edit'))->assertOk()->assertDontSee('https://social.example.test/me', false);
    }
}
