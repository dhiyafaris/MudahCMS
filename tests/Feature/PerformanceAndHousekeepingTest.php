<?php

namespace Tests\Feature;

use App\Models\FormSubmission;
use App\Models\Page;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\SiteMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PerformanceAndHousekeepingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
    }

    public function test_directory_scans_are_reused_until_a_file_changes(): void
    {
        $dir = storage_path('framework/testing/scan-probe');
        File::ensureDirectoryExists($dir);
        File::put($dir.'/addon.json', json_encode(['name' => 'Probe', 'version' => '1.0.0', 'description' => 'x', 'slots' => ['shortcode']]));
        File::put($dir.'/style.css', '');
        File::put($dir.'/template.html', '<b>hello!</b>');

        try {
            $memo = new \ReflectionProperty(ExtensionSecurityScanner::class, 'scanMemo');
            $memo->setValue(null, []);

            $this->assertTrue(ExtensionSecurityScanner::validateAddonDirectory($dir)['valid']);
            $this->assertTrue(ExtensionSecurityScanner::validateAddonDirectory($dir)['valid']);
            $this->assertCount(1, $memo->getValue(), 'the second call reuses the first scan');

            // Same size, same second: the scan must still see the new content.
            File::put($dir.'/template.html', '<?php ev(); ?>');
            $this->assertFalse(ExtensionSecurityScanner::validateAddonDirectory($dir)['valid']);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** @return list<string> */
    private function queriesFor(string $url): array
    {
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });
        $this->get($url)->assertOk();

        return $sql;
    }

    public function test_builder_home_page_skips_the_theme_home_queries(): void
    {
        SiteMode::apply(SiteMode::MODE_BUSINESS);
        Cms::flushMemoryCache();
        $this->assertTrue(Page::where('is_home', true)->first()?->hasSections() ?? false, 'the starter layout builds a builder home page');

        $joined = implode("\n", $this->queriesFor('/'));
        $this->assertStringNotContainsString('"bio_links"', $joined);
        $this->assertStringNotContainsString('"gallery_items"', $joined);
    }

    public function test_theme_home_only_loads_enabled_modules(): void
    {
        Page::query()->update(['is_home' => false]);
        Cms::setSetting('module_gallery', '0', 'modules');
        Cms::setSetting('module_bio_links', '1', 'modules');
        Cms::flushMemoryCache();

        $joined = implode("\n", $this->queriesFor('/'));
        $this->assertStringNotContainsString('"gallery_items"', $joined);
        $this->assertStringContainsString('"bio_links"', $joined);
    }

    /** SESSION_SECURE_COOKIE left empty: the cookie follows the request (Secure on HTTPS, still works on HTTP). */
    public function test_session_cookie_is_secure_on_https_only(): void
    {
        $sessionCookie = fn ($response) => collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        $this->assertTrue($sessionCookie($this->get('https://localhost/')->assertOk())->isSecure());
        $this->assertFalse($sessionCookie($this->get('http://localhost/')->assertOk())->isSecure());
    }

    public function test_form_messages_are_kept_until_the_owner_picks_a_period(): void
    {
        $old = FormSubmission::create(['addon_slug' => 'contact-form', 'form_title' => 'Contact', 'data' => ['Name' => 'Old'], 'is_read' => true]);
        $old->forceFill(['created_at' => now()->subMonths(13)])->save();
        $recent = FormSubmission::create(['addon_slug' => 'contact-form', 'form_title' => 'Contact', 'data' => ['Name' => 'New'], 'is_read' => false]);

        // Default: keep everything.
        $this->assertSame(0, FormSubmission::pruneExpired(force: true));
        $this->assertTrue($old->fresh() !== null);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'site_title' => 'Site',
            'active_theme' => 'starter',
            'site_locale' => 'en',
            'security_settings_present' => '1',
            'security_admin_path' => 'admin',
            'form_retention_months' => '12',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertTrue(SecurityLog::where('event', 'form_messages_pruned')->exists());
    }

    public function test_editors_cannot_set_the_retention_period(): void
    {
        $editor = User::where('email', 'client@example.com')->firstOrFail();
        $this->actingAs($editor)->put(route('admin.settings.update'), [
            'site_title' => 'Site',
            'security_settings_present' => '1',
            'form_retention_months' => '6',
        ])->assertRedirect();

        Cms::flushMemoryCache();
        $this->assertSame(0, FormSubmission::retentionMonths());
    }
}
