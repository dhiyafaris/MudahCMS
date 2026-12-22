<?php

namespace Tests\Feature;

use App\Models\BioLink;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\Ai\AiThemeClient;
use App\Support\Cms;
use App\Support\SiteMode;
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
            ]]),
            'openrouter.ai/*' => Http::response(['data' => [
                ['id' => 'google/a', 'architecture' => ['output_modalities' => ['text']]], ['id' => 'google/a:batch'],
                ['id' => 'google/pics', 'architecture' => ['output_modalities' => ['video']]],
            ]]),
            'api.anthropic.com/*' => Http::response(['data' => [['id' => 'claude-sonnet-5-6'], ['id' => 'claude-haiku-5-5']]]),
            'ai.example.com/v1/models' => Http::response(['data' => [['id' => 'my-model']]]),
        ]);

        foreach ([
            'gemini' => ['gemini-3.5-flash-lite'], 'openai' => ['gpt-6-luna', 'gpt-old'], 'openrouter' => ['google/a'],
            'anthropic' => ['claude-sonnet-5-6', 'claude-haiku-5-5'], 'openai_compatible' => ['my-model'],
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
        $data = ['title' => 'New', 'url' => 'https://example.org', 'button_style' => 'highlight', 'sort_order' => 2, 'is_active' => '1', 'editing' => $link->id];

        $this->actingAs($this->admin)->get(route('admin.bio-links.index'))->assertOk()->assertSee(route('admin.bio-links.update', $link), false);
        $this->put(route('admin.bio-links.update', $link), $data)->assertSessionHasNoErrors();
        $this->assertSame(['New', 'https://example.org', 'highlight', true], [$link->refresh()->title, $link->url, $link->button_style, $link->is_active]);

        // A refused edit opens again with what was typed, and the "add" form stays empty.
        $html = $this->from(route('admin.bio-links.index'))->followingRedirects()
            ->put(route('admin.bio-links.update', $link), ['title' => 'Typed', 'url' => 'javascript:alert(1)'] + $data)->getContent();
        $this->assertSame(1, substr_count($html, 'value="Typed"'));
        $this->assertMatchesRegularExpression('/<details[^>]* open/', $html);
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
        $this->assertSame($out, $sell(5, Product::STOCK_IN_STOCK, 5, $out));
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
        $this->getJson('/cms-api/media')->assertNotFound();
    }
}
