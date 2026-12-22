<?php

namespace Tests\Feature;

use App\Models\BioLink;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\User;
use App\Support\Ai\AiThemeClient;
use App\Support\Cms;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class WikiReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('role', 'super_admin')->firstOrFail();
    }

    /** @return array<string, array{string, int, string, array<string, mixed>}> */
    public static function retiredModels(): array
    {
        $chat = ['choices' => [['message' => ['content' => 'the answer']]]];

        return [
            'anthropic' => ['anthropic', 404, 'model: old-model', ['stop_reason' => 'end_turn', 'content' => [
                ['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'the '], ['type' => 'text', 'text' => 'answer'],
            ]]],
            'openai' => ['openai', 404, 'The model `old-model` does not exist', $chat],
            'openrouter' => ['openrouter', 400, 'old-model is not a valid model ID', $chat],
        ];
    }

    /** @param  array<string, mixed>  $answer */
    #[DataProvider('retiredModels')]
    public function test_a_retired_ai_model_is_replaced_by_the_default(string $provider, int $status, string $error, array $answer): void
    {
        AiThemeClient::saveConfig($provider, 'old-model', 'test-key');
        Http::fake(fn (Request $r) => $r['model'] === 'old-model'
            ? Http::response(['error' => ['message' => $error]], $status)
            : Http::response($answer));

        $this->assertSame('the answer', AiThemeClient::complete('system', 'user'));
        $this->assertSame(AiThemeClient::providers()[$provider]['default_model'], AiThemeClient::configSummary()['model']);
    }

    public function test_other_ai_errors_and_custom_endpoints_keep_the_chosen_model(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Bad key']], 401), '*' => Http::response('gone', 404)]);

        foreach (['openai', 'openai_compatible'] as $provider) {
            AiThemeClient::saveConfig($provider, 'my-model', 'test-key', 'https://ai.example.com/v1/chat/completions');
            try {
                AiThemeClient::complete('system', 'user');
                $this->fail('Expected an error');
            } catch (RuntimeException) {
                $this->assertSame('my-model', AiThemeClient::configSummary()['model']);
            }
        }
        Http::assertSentCount(2);
    }

    public function test_the_model_list_shows_only_text_models(): void
    {
        $this->actingAs($this->admin);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['models' => [
                ['name' => 'models/gemini-3.5-flash-lite', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-embedding-2', 'supportedGenerationMethods' => ['embedContent']],
            ]]),
            'api.openai.com/*' => Http::response(['data' => [
                ['id' => 'gpt-old', 'created' => 1], ['id' => 'gpt-6-luna', 'created' => 9], ['id' => 'gpt-4o-mini-tts', 'created' => 8],
                ['id' => 'gpt-3.5-turbo-instruct'], ['id' => 'gpt-4o-search-preview'],
            ]]),
            'openrouter.ai/*' => Http::response(['data' => [
                ['id' => 'google/a', 'architecture' => ['output_modalities' => ['text']]], ['id' => 'google/a:batch'],
                ['id' => 'google/pics', 'architecture' => ['output_modalities' => ['video']]],
            ]]),
            'api.anthropic.com/*' => Http::response(['data' => [['id' => 'claude-sonnet-5-6'], ['id' => 'claude-haiku-5-5']]]),
            'ai.example.com/v1/models' => Http::response(['data' => [['id' => 'my-model'], ['id' => 'llama-3.3-70b-instruct']]]),
        ]);

        foreach ([
            'gemini' => ['gemini-3.5-flash-lite'], 'openai' => ['gpt-6-luna', 'gpt-old'], 'openrouter' => ['google/a'],
            'anthropic' => ['claude-sonnet-5-6', 'claude-haiku-5-5'], 'openai_compatible' => ['my-model', 'llama-3.3-70b-instruct'],
        ] as $provider => $models) {
            $this->postJson(route('admin.ai-themes.models'), [
                'ai_provider' => $provider, 'ai_api_key' => 'typed-key', 'ai_base_url' => 'https://ai.example.com/v1/chat/completions',
            ])->assertOk()->assertExactJson(['models' => $models]);
        }
    }

    public function test_the_model_list_never_sends_the_saved_key_elsewhere_or_shows_it(): void
    {
        $this->actingAs($this->admin);
        $url = route('admin.ai-themes.models');
        AiThemeClient::saveConfig('openai', 'gpt-6-luna', 'saved-secret-key');
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Bad key saved-secret-key']], 401), '*' => Http::response(['data' => []])]);

        $this->assertStringNotContainsString('saved-secret-key', $this->postJson($url, ['ai_provider' => 'openai'])->assertStatus(422)->getContent());
        $this->postJson($url, ['ai_provider' => 'anthropic'])->assertStatus(422)->assertJson(['message' => __('cms.ai.models_need_key')]);
        $this->postJson($url, ['ai_provider' => 'openai_compatible', 'ai_base_url' => 'https://other.example.com/v1'])->assertOk();

        AiThemeClient::saveConfig('openai_compatible', 'm', 'saved-secret-key', 'https://ai.example.com/v1');
        $this->postJson($url, ['ai_provider' => 'openai_compatible', 'ai_base_url' => 'https://other.example.com/v1'])->assertOk();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'other.example.com') && $r->hasHeader('Authorization'));

        $this->actingAs(User::where('role', '!=', 'super_admin')->firstOrFail())->postJson($url, ['ai_provider' => 'openai'])->assertForbidden();
    }

    public function test_a_saved_key_is_removed_when_the_provider_or_address_changes(): void
    {
        $this->actingAs($this->admin);
        $save = fn (array $data) => $this->put(route('admin.ai-themes.provider'), $data + ['ai_model' => 'm', 'ai_api_key' => '', 'ai_base_url' => '']);
        $has = fn () => AiThemeClient::configSummary()['has_key'];

        $save(['ai_provider' => 'openai', 'ai_api_key' => 'saved-secret-key']);
        $save(['ai_provider' => 'openai', 'ai_model' => 'other'])->assertSessionHas('success', __('cms.ai.provider_saved'));
        $this->assertTrue($has(), 'Changing only the model keeps the key.');
        $save(['ai_provider' => 'openai_compatible', 'ai_base_url' => 'https://a.example.com/v1'])->assertSessionHas('success', __('cms.ai.provider_saved_key_removed'));
        $this->assertFalse($has());

        $save(['ai_provider' => 'openai_compatible', 'ai_base_url' => 'https://a.example.com/v1', 'ai_api_key' => 'saved-secret-key']);
        $save(['ai_provider' => 'openai_compatible', 'ai_base_url' => 'https://a.example.com/v1/chat/completions']);
        $this->assertTrue($has(), 'The same address written in full keeps the key.');
        $save(['ai_provider' => 'openai_compatible', 'ai_base_url' => 'https://b.example.com/v1']);
        $this->assertFalse($has());
    }

    public function test_a_custom_base_address_works_for_chats_too(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);
        foreach ([
            'https://a.example.com/openai/v1' => 'https://a.example.com/openai/v1/chat/completions',
            'https://b.example.com/' => 'https://b.example.com/chat/completions',
            'https://c.example.com/v1/chat/completions?v=2' => 'https://c.example.com/v1/chat/completions?v=2',
            'https://d.example.com/my-proxy' => 'https://d.example.com/my-proxy',
        ] as $typed => $sent) {
            AiThemeClient::saveConfig('openai_compatible', 'm', 'k', $typed);
            AiThemeClient::complete('system', 'user');
            Http::assertSent(fn (Request $r) => $r->url() === $sent);
        }
    }

    public function test_only_a_missing_model_switches_the_model_and_says_so(): void
    {
        $default = AiThemeClient::providers()['openrouter']['default_model'];
        AiThemeClient::saveConfig('openrouter', 'mine/model', 'k');
        Http::fakeSequence()
            ->push(['error' => ['message' => 'No endpoints found matching your data policy.']], 404)
            ->push(['error' => ['message' => 'No endpoints found for mine/model.']], 404)
            ->push(['error' => ['message' => 'Out of credit']], 402)
            ->push(['error' => ['message' => 'mine/model is not a valid model ID']], 400)
            ->push(['choices' => [['message' => ['content' => 'ok']]]]);
        $error = function (): string {
            try {
                AiThemeClient::complete('system', 'user');
            } catch (RuntimeException $e) {
                return $e->getMessage();
            }

            return '';
        };

        $this->assertStringNotContainsString(__('cms.ai.model_gone_hint'), $error());
        $both = $error();
        $this->assertStringContainsString('No endpoints found for mine/model', $both);
        $this->assertStringContainsString('Out of credit', $both);
        $this->assertSame('mine/model', AiThemeClient::configSummary()['model'], 'Nothing worked, so nothing changes.');

        $this->assertSame('', $error());
        $this->assertSame($default, AiThemeClient::configSummary()['model']);
        $this->actingAs($this->admin)->withSession(['ai_model_switched' => session('ai_model_switched')])
            ->get(route('admin.ai-themes.index'))->assertSee(__('cms.ai.model_switched', ['old' => 'mine/model', 'new' => $default]));
    }

    public function test_a_cut_off_claude_answer_is_an_error(): void
    {
        AiThemeClient::saveConfig('anthropic', 'claude-sonnet-5-6', 'test-key');
        Http::fake(['*' => Http::response(['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => 'half a th']]])]);

        $this->expectExceptionMessage('ran out of room');
        AiThemeClient::complete('system', 'user');
    }

    public function test_a_theme_preview_lasts_across_the_sites_own_links(): void
    {
        Page::where('slug', 'about-us')->firstOrFail()->update([
            'body' => '<p><a href="/about-us?x=1#team">in</a> <a href="https://example.com/a">out</a> <a href="/uploads/menu.pdf">file</a> <a href="mailto:a@example.com">mail</a> <a href="#top">top</a></p>',
        ]);

        $html = $this->actingAs($this->admin)->get('/about-us?preview_theme=showcase')->assertOk()
            ->assertSee(__('cms.studio.preview_bar_exit'))->getContent();

        $this->assertStringContainsString('href="'.e(url('/about-us').'?preview_theme=showcase').'"', $html);
        $this->assertStringContainsString('href="/about-us?x=1&amp;preview_theme=showcase#team"', $html);
        foreach (['https://example.com/a', '/uploads/menu.pdf', 'mailto:a@example.com', '#top', route('admin.dashboard')] as $untouched) {
            $this->assertStringContainsString('href="'.$untouched.'"', $html);
        }
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('home'), '/').'" data-cms-exit-preview/', $html);

        // Without a preview nothing is added, and visitors can't preview at all.
        $this->get('/about-us')->assertDontSee('preview_theme', false);
        auth()->logout();
        $this->get('/about-us?preview_theme=showcase')->assertDontSee('preview_theme=', false);
    }

    public function test_the_blog_layout_leaves_your_own_uncategorised_posts_alone(): void
    {
        $post = Post::create(['title' => 'Mine', 'slug' => 'mine', 'body' => '<p>x</p>', 'status' => Post::STATUS_PUBLISHED, 'published_at' => now(), 'author_id' => $this->admin->id]);

        SiteMode::seedSampleDataForMode(SiteMode::MODE_BLOG);

        $this->assertNull($post->refresh()->category);
        $this->assertSame('Updates', Post::where('slug', 'welcome-to-our-new-website')->value('category'));
    }

    public function test_a_bio_link_can_be_edited(): void
    {
        $link = BioLink::create(['title' => 'Old', 'url' => 'https://example.com', 'button_style' => 'default', 'sort_order' => 1, 'is_active' => true]);
        $link->forceFill(['click_count' => 7])->save();
        $data = ['title' => 'New', 'url' => 'https://example.org', 'button_style' => 'highlight', 'sort_order' => 2, 'is_active' => '1', 'editing' => $link->id];

        $this->actingAs($this->admin)->get(route('admin.bio-links.index'))->assertOk()->assertSee(route('admin.bio-links.update', $link), false);
        $this->put(route('admin.bio-links.update', $link), $data)->assertSessionHasNoErrors();
        $this->assertSame(['New', 'https://example.org', 'highlight', true], [$link->refresh()->title, $link->url, $link->button_style, $link->is_active]);

        $this->assertSame(7, (int) $link->click_count, 'Clicks are kept.');

        // A refused edit opens again with what was typed, and the "add" form stays empty.
        $html = $this->from(route('admin.bio-links.index'))->followingRedirects()
            ->put(route('admin.bio-links.update', $link), ['title' => 'Typed', 'url' => 'javascript:alert(1)'] + $data)->getContent();
        $this->assertSame(1, substr_count($html, 'value="Typed"'));
        $this->assertMatchesRegularExpression('/<details[^>]* open/', $html);

        // A refused new link keeps the chosen style too.
        $this->from(route('admin.bio-links.index'))->followingRedirects()
            ->post(route('admin.bio-links.store'), ['title' => 'X', 'url' => 'javascript:alert(1)', 'button_style' => 'outline'])
            ->assertSee('<option value="outline" selected', false);
    }

    public function test_a_new_quantity_puts_a_sold_out_product_back_on_sale(): void
    {
        $sell = function (?int $had, string $was, int $now, string $chosen): string {
            $p = Product::create(['name' => 'Kek', 'slug' => uniqid('kek'), 'price_sen' => 1000, 'stock_status' => $was, 'stock_qty' => $had, 'is_active' => true]);
            $this->actingAs($this->admin)->put(route('admin.products.update', $p), [
                'name' => 'Kek', 'price' => '10', 'stock_status' => $chosen, 'stock_qty' => $now, 'is_active' => '1',
            ])->assertSessionHasNoErrors();

            return $p->refresh()->stock_status;
        };
        $out = Product::STOCK_OUT_OF_STOCK;
        $low = Product::lowStockThreshold();

        $this->assertSame(Product::STOCK_IN_STOCK, $sell(0, $out, $low + 1, $out));
        $this->assertSame(Product::STOCK_LOW_STOCK, $sell(0, $out, $low, $out));
        $this->assertSame($out, $sell(0, $out, 0, $out));
        // Taken off sale by hand
        $this->assertSame($out, $sell(5, $out, 9, $out));
        $this->assertSame($out, $sell(null, $out, 9, $out), 'Never counted, so it did not run out.');
        $this->assertSame($out, $sell(5, Product::STOCK_IN_STOCK, 5, $out));
    }

    public function test_saving_a_product_keeps_stock_sold_while_the_form_was_open(): void
    {
        $p = Product::create(['name' => 'Kek', 'slug' => 'kek', 'price_sen' => 1000, 'stock_status' => Product::STOCK_IN_STOCK, 'stock_qty' => 9, 'is_active' => true]);
        $this->actingAs($this->admin)->get(route('admin.products.edit', $p))->assertOk()
            ->assertSee('name="stock_qty_was" value="9"', false)->assertSee('name="stock_status_was" value="in_stock"', false);
        $save = fn (int $qty) => $this->put(route('admin.products.update', $p), [
            'name' => 'Kek Lapis', 'price' => '10', 'is_active' => '1', 'stock_status' => 'in_stock', 'stock_status_was' => 'in_stock',
            'stock_qty' => $qty, 'stock_qty_was' => '9',
        ])->assertSessionHasNoErrors();

        // Everything sold while someone changed the name
        Product::whereKey($p->id)->update(['stock_qty' => 0, 'stock_status' => Product::STOCK_OUT_OF_STOCK]);
        $save(9);
        $p->refresh();
        $this->assertSame(['Kek Lapis', 0, Product::STOCK_OUT_OF_STOCK], [$p->name, $p->stock_qty, $p->stock_status]);

        $save(20);
        $this->assertSame([20, Product::STOCK_IN_STOCK], [$p->refresh()->stock_qty, $p->stock_status], 'A quantity the owner typed is saved and puts it back on sale.');
    }

    public function test_a_preview_page_too_big_to_search_keeps_its_content(): void
    {
        $keep = new \ReflectionMethod(ThemeManager::class, 'keepPreviewOnLinks');
        $page = '<a '.str_repeat('data-x="1" ', 110000).'>big</a>';
        $limit = ini_set('pcre.backtrack_limit', '1000');
        try {
            $this->assertTrue($page === $keep->invoke(null, $page, 'editorial'), 'The page came out changed or empty.');
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
        }
    }

    public function test_old_click_to_edit_text_is_offered_only_where_some_is_saved(): void
    {
        $link = route('admin.blocks.index');
        $this->actingAs($this->admin)->get(route('admin.system.index'))->assertOk()->assertDontSee($link, false);

        ContentBlock::create(['key' => 'home.hero_title', 'type' => 'text', 'page_group' => 'home', 'content' => 'Saved before']);
        Cms::flushMemoryCache();

        $this->get(route('admin.system.index'))->assertSee($link, false);
        $this->get($link)->assertOk()->assertSee('Saved before');
        $this->get('/')->assertSee('Saved before')->assertDontSee('data-cms=', false);

        // Changing or removing it keeps the earlier text in Version History, ready to bring back.
        $block = ContentBlock::where('key', 'home.hero_title')->firstOrFail();
        $this->put(route('admin.blocks.update', $block), ['content' => 'Changed'])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Changed');
        $this->delete(route('admin.blocks.destroy', $block))->assertRedirect();
        $this->assertFalse(ContentBlock::exists());
        $first = Revision::where('resource_type', Revision::TYPE_BLOCK)->oldest('id')->firstOrFail();
        $this->post(route('admin.revisions.restore', $first))->assertSessionHasNoErrors();
        $this->assertSame('Saved before', ContentBlock::where('key', 'home.hero_title')->value('content'));
        $this->getJson('/cms-api/media')->assertNotFound();
    }
}
