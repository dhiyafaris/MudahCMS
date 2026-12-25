<?php

namespace Tests\Feature;

use App\Models\AiApiToken;
use App\Models\Revision;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Ai\AiThemeClient;
use App\Support\Cms;
use App\Support\Security\SecretScrubber;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiApiHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var list<string> */
    private array $cleanupDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            File::deleteDirectory($dir);
        }
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function themeFiles(string $headline = 'Hello'): array
    {
        return [
            'theme.json' => json_encode(['name' => 'AI Test', 'version' => '1.0.0', 'author' => 'AI', 'description' => 'x']),
            'templates/layout.html' => '<!DOCTYPE html><html><head><title>{{ meta_title }}</title>{{{ slot.head }}}</head><body>{{{ slot.body_start }}}<main>{{{ slot.content }}}</main>{{{ slot.footer_top }}}{{{ slot.body_end }}}</body></html>',
            'templates/home.html' => '<section><h1>'.$headline.'</h1></section>',
            'assets/css/style.css' => 'body { margin: 0; }',
        ];
    }

    private function track(string $slug): void
    {
        $this->cleanupDirs[] = base_path('themes/'.$slug);
        $this->cleanupDirs[] = public_path('theme-assets/'.$slug);
    }

    public function test_unticked_allow_publish_gives_no_publish_ability(): void
    {
        $this->actingAs($this->admin)->post(route('admin.ai-themes.tokens.create'), [
            'token_name' => 'Cursor', 'current_password' => 'password', 'allow_publish' => '0',
        ])->assertRedirect();

        $this->assertFalse(AiApiToken::latest('id')->firstOrFail()->hasAbility('themes:publish'));
    }

    public function test_tokens_expire_after_the_chosen_period(): void
    {
        $this->actingAs($this->admin)->post(route('admin.ai-themes.tokens.create'), ['token_name' => 'Default', 'current_password' => 'password'])->assertRedirect();
        $default = AiApiToken::latest('id')->firstOrFail();
        $this->assertSame(90, (int) round(now()->diffInDays($default->expires_at)));

        $this->actingAs($this->admin)->post(route('admin.ai-themes.tokens.create'), ['token_name' => 'Forever', 'current_password' => 'password', 'expires_in' => 'never'])->assertRedirect();
        $this->assertNull(AiApiToken::latest('id')->firstOrFail()->expires_at);

        $this->actingAs($this->admin)->post(route('admin.ai-themes.tokens.create'), ['token_name' => 'Bad', 'current_password' => 'password', 'expires_in' => '9999'])
            ->assertSessionHasErrors('expires_in');

        $plain = AiApiToken::issue($this->admin, 'Short', AiApiToken::DEFAULT_ABILITIES, now()->addDays(30))['plain_text'];
        $this->withToken($plain)->getJson('/api/ai/v1/theme-spec')->assertOk();

        $this->travel(31)->days();
        $this->withToken($plain)->getJson('/api/ai/v1/theme-spec')->assertUnauthorized();
        $this->actingAs($this->admin)->get(route('admin.ai-themes.index'))->assertOk()->assertSee(__('cms.ai.token_expired'));
    }

    public function test_write_only_token_cannot_change_the_live_theme(): void
    {
        $slug = 'ai-live-theme';
        $this->track($slug);
        $this->assertTrue(ThemeManager::applyBundle($slug, $this->themeFiles('Original'), $this->admin->id, true)['published']);
        Cms::flushMemoryCache();

        $writer = AiApiToken::issue($this->admin, 'Writer', ['themes:read', 'themes:write'])['plain_text'];
        $this->withToken($writer)->postJson('/api/ai/v1/themes', ['slug' => $slug, 'files' => $this->themeFiles('Hacked')])
            ->assertForbidden();

        $this->assertStringContainsString('Original', File::get(base_path("themes/{$slug}/templates/home.html")));

        // A draft under another slug is still fine.
        $this->track('ai-draft-theme');
        $this->withToken($writer)->postJson('/api/ai/v1/themes', ['slug' => 'ai-draft-theme', 'files' => $this->themeFiles()])
            ->assertCreated();
    }

    public function test_ai_bundles_cannot_carry_javascript(): void
    {
        $this->track('ai-js-theme');

        $withJsFile = $this->themeFiles() + ['assets/js/main.js' => 'console.log(1)'];
        $this->assertFalse(ThemeManager::applyBundle('ai-js-theme', $withJsFile)['ok']);

        $inlineScript = $this->themeFiles('<script>fetch("/x")</script>');
        $this->assertFalse(ThemeManager::applyBundle('ai-js-theme', $inlineScript)['ok']);

        $handler = $this->themeFiles('<img src="a.png" onerror="alert(1)">');
        $this->assertFalse(ThemeManager::applyBundle('ai-js-theme', $handler)['ok']);

        $this->assertDirectoryDoesNotExist(base_path('themes/ai-js-theme'));
    }

    public function test_bundles_have_size_limits(): void
    {
        $this->track('ai-big-theme');
        $big = $this->themeFiles();
        $big['assets/css/style.css'] = str_repeat('a', 250_000);

        $res = ThemeManager::applyBundle('ai-big-theme', $big);
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('too large', implode(' ', $res['errors']));
    }

    public function test_read_ability_is_enforced(): void
    {
        $writeOnly = AiApiToken::issue($this->admin, 'W', ['themes:write'])['plain_text'];

        $this->withToken($writeOnly)->getJson('/api/ai/v1/theme-spec')->assertForbidden();
        $this->withToken($writeOnly)->getJson('/api/ai/v1/themes')->assertForbidden();
        $this->withToken($writeOnly)->postJson('/api/ai/v1/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_themes', 'arguments' => []],
        ])->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_mcp_follows_json_rpc(): void
    {
        $bearer = AiApiToken::issue($this->admin, 'MCP')['plain_text'];

        // Notification: no reply body.
        $this->withToken($bearer)->postJson('/api/ai/v1/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertStatus(202);

        // Batch: one reply per request.
        $this->withToken($bearer)->postJson('/api/ai/v1/mcp', [
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
        ])->assertOk()->assertJsonCount(2)->assertJsonPath('1.id', 2);

        // Unknown method and tool use the JSON-RPC error codes (HTTP stays 200).
        $this->withToken($bearer)->postJson('/api/ai/v1/mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'nope'])
            ->assertOk()->assertJsonPath('error.code', -32601);
        $this->withToken($bearer)->postJson('/api/ai/v1/mcp', [
            'jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'nope', 'arguments' => []],
        ])->assertOk()->assertJsonPath('error.code', -32602);

        // Client's protocol version is echoed when supported.
        $this->withToken($bearer)->postJson('/api/ai/v1/mcp', [
            'jsonrpc' => '2.0', 'id' => 5, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26'],
        ])->assertJsonPath('result.protocolVersion', '2025-03-26');
    }

    public function test_failed_token_guesses_are_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->withToken('mcms_wrong_'.$i)->getJson('/api/ai/v1/theme-spec')->assertUnauthorized();
        }

        $this->withToken('mcms_wrong_last')->getJson('/api/ai/v1/theme-spec')->assertStatus(429);
    }

    public function test_ai_addon_overwrite_keeps_a_snapshot(): void
    {
        $slug = 'ai-snapshot-addon';
        $this->cleanupDirs[] = AddonManager::addonsPath().'/'.$slug;
        $files = fn (string $t) => [
            'addon.json' => json_encode(['name' => 'Snap', 'version' => '1.0.0', 'description' => 'x', 'slots' => ['shortcode']]),
            'template.html' => "<p>{$t}</p>",
        ];

        $this->assertTrue(AddonManager::applyBundle($slug, $files('First'), false, $this->admin->id)['ok']);
        $this->assertTrue(AddonManager::applyBundle($slug, $files('Second'), false, $this->admin->id)['ok']);

        $rev = Revision::where('resource_type', Revision::TYPE_ADDON_FILE)->where('resource_key', $slug.':template.html')->firstOrFail();
        $this->assertSame('<p>First</p>', $rev->payload['content']);

        $this->actingAs($this->admin)->post(route('admin.revisions.restore', $rev))->assertRedirect();
        $this->assertSame('<p>First</p>', File::get(AddonManager::addonsPath()."/{$slug}/template.html"));
    }

    public function test_gemini_key_is_sent_in_a_header_and_never_shown_in_errors(): void
    {
        AiThemeClient::saveConfig('gemini', 'gemini-test', 'AIzaSecretKey123456');
        Cms::flushMemoryCache();
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad request']], 400)]);

        try {
            AiThemeClient::complete('sys', 'user');
            $this->fail('Expected an exception');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('AIzaSecretKey123456', $e->getMessage());
        }

        Http::assertSent(fn (HttpRequest $r) => ! str_contains($r->url(), 'AIzaSecretKey123456')
            && $r->header('x-goog-api-key') === ['AIzaSecretKey123456']);

        $this->assertSame(
            'cURL error 6: could not resolve [api.telegram.org] and [hidden]',
            SecretScrubber::clean('cURL error 6: could not resolve https://api.telegram.org/bot123:ABCsecret/sendMessage and 123:ABCsecret', ['123:ABCsecret'])
        );
    }
}
