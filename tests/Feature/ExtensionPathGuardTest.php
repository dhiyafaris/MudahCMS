<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AddonManager;
use App\Support\Ai\AiThemeSpec;
use App\Support\Cms;
use App\Support\ExtensionSlug;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ExtensionPathGuardTest extends TestCase
{
    use RefreshDatabase;

    private const DUPLICATE_TARGET = 'path-guard-copy';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
    }

    protected function tearDown(): void
    {
        // Clean up in case a regression ever lets the duplicate through.
        File::deleteDirectory(ThemeManager::themesPath().'/'.self::DUPLICATE_TARGET);
        File::deleteDirectory(public_path('theme-assets/'.self::DUPLICATE_TARGET));

        parent::tearDown();
    }

    public function test_slug_and_relative_path_rules(): void
    {
        foreach (['starter', 'my-theme', 'a', 'shop_v2', str_repeat('a', 60)] as $ok) {
            $this->assertTrue(ExtensionSlug::isValid($ok), $ok);
        }
        foreach (['', '.', '..', '../x', 'Starter', '-x', 'a/b', 'a\\b', 'a b', str_repeat('a', 61)] as $bad) {
            $this->assertFalse(ExtensionSlug::isValid($bad), $bad);
        }

        foreach (['theme.json', 'templates/home.html', 'assets/css/style.css'] as $ok) {
            $this->assertTrue(ExtensionSlug::isSafeRelativePath($ok), $ok);
        }
        foreach (['', '../.env', 'templates/../../.env', '/etc/passwd', 'templates//a.html', 'templates/a.html:x.js', 'C:/x', "a\0b", 'a\\b', './a'] as $bad) {
            $this->assertFalse(ExtensionSlug::isSafeRelativePath($bad), $bad);
        }

        $this->assertNull(ExtensionSlug::directory(ThemeManager::themesPath(), '..'));
        $this->assertNull(ExtensionSlug::directory(ThemeManager::themesPath(), '.'));
        $this->assertNotNull(ExtensionSlug::directory(ThemeManager::themesPath(), 'starter'));
    }

    public function test_dot_slugs_never_match_delete_routes(): void
    {
        foreach (['/admin/themes/..', '/admin/themes/.', '/admin/themes/%2E%2E', '/admin/addons/..', '/admin/addons/%2E'] as $uri) {
            try {
                Route::getRoutes()->match(Request::create($uri, 'DELETE'));
                $this->fail("Route unexpectedly matched {$uri}");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_duplicate_rejects_paths_outside_themes(): void
    {
        $superAdmin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post('/admin/themes/duplicate', [
                'source_slug' => '../vendor/symfony/error-handler/Resources',
                'new_slug' => self::DUPLICATE_TARGET,
                'new_name' => 'Path Guard Copy',
            ])
            ->assertRedirect();

        $this->assertDirectoryDoesNotExist(ThemeManager::themesPath().'/'.self::DUPLICATE_TARGET);
        $this->assertDirectoryDoesNotExist(public_path('theme-assets/'.self::DUPLICATE_TARGET));
    }

    public function test_managers_refuse_traversal_slugs(): void
    {
        $this->assertFalse(ThemeManager::activate('..')['ok']);
        $this->assertFalse(AddonManager::setEnabled('..', true)['ok']);
        $this->assertSame([], ThemeManager::listEditableFiles('..'));
        $this->assertSame([], AiThemeSpec::readThemeContextFiles('../..'));
        $this->assertSame('starter', Cms::activeTheme());
    }

    public function test_ai_bundle_rejects_windows_stream_and_traversal_paths(): void
    {
        foreach (['templates/layout.html:evil.js', 'templates/../../.env', 'assets/css/./x.css'] as $path) {
            $result = ThemeManager::applyBundle('path-guard-ai', [
                'theme.json' => '{"name":"x"}',
                $path => 'body{}',
            ]);

            $this->assertFalse($result['ok'], $path);
        }

        $this->assertDirectoryDoesNotExist(ThemeManager::themesPath().'/path-guard-ai');
    }

    public function test_theme_assets_folder_blocks_script_execution(): void
    {
        $htaccess = public_path('theme-assets/.htaccess');

        $this->assertFileExists($htaccess);
        $this->assertStringContainsString('Require all denied', (string) File::get($htaccess));
        $this->assertStringContainsString('php', (string) File::get($htaccess));
    }
}
