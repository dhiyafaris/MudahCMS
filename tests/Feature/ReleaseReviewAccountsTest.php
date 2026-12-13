<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Models\AiApiToken;
use App\Models\User;
use App\Support\Cms;
use App\Support\ExtensionSlug;
use App\Support\HtmlSanitizer;
use App\Support\Security\SessionList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Accounts, extensions and API fixes from the v1.1.3 pre-release review. */
class ReleaseReviewAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
    }

    public function test_cli_password_reset_lifts_the_account_sign_in_lock(): void
    {
        $key = 'mudah-login-account:'.sha1('admin@example.com');
        for ($i = 0; $i < 12; $i++) {
            RateLimiter::hit($key, 900);
        }
        $this->assertTrue(RateLimiter::tooManyAttempts($key, 10));

        $this->artisan('cms:reset-password', ['email' => 'ADMIN@example.com', '--no-interaction' => true])->assertSuccessful();

        $this->assertFalse(RateLimiter::tooManyAttempts($key, 10));
        AuthController::clearAccountLock('x@example.com'); // harmless when nothing is locked
    }

    public function test_reset_links_use_the_saved_site_address_not_the_request_host(): void
    {
        $build = new \ReflectionMethod(PasswordResetController::class, 'linkFromSiteUrl');
        $link = fn () => $build->invoke(null, fn () => route('password.reset', ['token' => 't', 'email' => 'a@b.c']));

        config(['app.url' => 'https://client-site.my']);
        $this->get('http://evil.example/'); // a forged Host on the current request
        $this->assertStringStartsWith('https://client-site.my/', $link());
        $this->assertStringStartsWith('http://evil.example/', route('home').'/'); // forcing was undone

        config(['app.url' => 'http://localhost']); // placeholder: fall back to the request
        $this->assertStringStartsWith('http://evil.example/', $link());
    }

    public function test_signing_out_another_device_also_ends_its_remember_me_cookie(): void
    {
        config(['session.driver' => 'database']);
        $this->admin->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => str_repeat('o', 40), 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);

        $this->assertTrue(SessionList::endOne($this->admin, str_repeat('o', 40), 'current'));
        $this->assertNotSame('old-token', $this->admin->fresh()->remember_token);
    }

    public function test_emails_are_saved_lowercase_so_mixed_case_accounts_can_sign_in(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Mixed',
            'email' => '  Mixed.Case@Example.COM ',
            'role' => User::ROLE_EDITOR,
            'password' => 'Str0ng-Passw0rd!x',
            'password_confirmation' => 'Str0ng-Passw0rd!x',
            'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'mixed.case@example.com')->exists());

        // The same address in other capitals is taken.
        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Again', 'email' => 'MIXED.case@example.com', 'role' => User::ROLE_EDITOR,
            'password' => 'Str0ng-Passw0rd!x', 'password_confirmation' => 'Str0ng-Passw0rd!x',
        ])->assertSessionHasErrors('email');

        // Rows saved before v1.1.3 are lowercased by the migration, unless that would clash.
        DB::table('users')->insert(['name' => 'Old', 'email' => 'Old.Owner@Example.com', 'password' => 'x', 'role' => 'editor', 'is_active' => 1]);
        DB::table('users')->insert(['name' => 'Clash', 'email' => 'ADMIN@example.com', 'password' => 'x', 'role' => 'editor', 'is_active' => 1]);
        (require database_path('migrations/2026_12_13_000003_lowercase_user_emails.php'))->up();
        $this->assertTrue(DB::table('users')->where('email', 'old.owner@example.com')->exists());
        $this->assertTrue(DB::table('users')->where('email', 'ADMIN@example.com')->exists());
    }

    public function test_extension_slugs_always_come_out_usable(): void
    {
        $this->assertSame('cool_theme', ExtensionSlug::normalize('_Cool_Theme'));
        $this->assertSame('my_theme', ExtensionSlug::normalize('my_theme'));
        $this->assertSame('kafe-kita', ExtensionSlug::normalize('Kafé  Kita!'));
        $this->assertSame(60, strlen(ExtensionSlug::normalize(str_repeat('ß', 40))));
        $this->assertTrue(ExtensionSlug::isValid(ExtensionSlug::normalize(str_repeat('ß', 40))));
        $this->assertSame('', ExtensionSlug::normalize('---'));
    }

    public function test_api_keeps_underscores_and_lists_only_the_tokens_own_themes(): void
    {
        $plain = AiApiToken::issue($this->admin, 'Scoped', ['themes:read', 'themes:write'], null, ['client_acme'])['plain_text'];
        $headers = ['Authorization' => 'Bearer '.$plain];

        $files = [
            'theme.json' => json_encode(['name' => 'Acme', 'version' => '1.0.0', 'author' => 'AI', 'description' => 'x']),
            'templates/layout.html' => '<!DOCTYPE html><html><head><title>{{ meta_title }}</title>{{{ slot.head }}}</head><body>{{{ slot.body_start }}}<main>{{{ slot.content }}}</main>{{{ slot.footer_top }}}{{{ slot.body_end }}}</body></html>',
            'templates/home.html' => '<section><h1>Acme</h1></section>',
            'assets/css/style.css' => 'body { margin: 0; }',
        ];
        try {
            $this->postJson('/api/ai/v1/themes', ['slug' => 'client_acme', 'files' => $files], $headers)
                ->assertSuccessful()->assertJsonPath('slug', 'client_acme');
            $this->assertDirectoryExists(base_path('themes/client_acme'));

            $listed = collect($this->getJson('/api/ai/v1/themes', $headers)->assertOk()->json('themes'))->pluck('slug')->all();
            $this->assertSame(['client_acme'], $listed);
        } finally {
            File::deleteDirectory(base_path('themes/client_acme'));
            File::deleteDirectory(public_path('theme-assets/client_acme'));
        }
    }

    public function test_add_on_inline_styles_cannot_hide_url_behind_escapes(): void
    {
        $out = HtmlSanitizer::sanitizeAddonHtml('<div style="background:u\72l(https://x.example/p.png)">a</div><p style="color:red">b</p>');
        $this->assertStringNotContainsString('u\72l', $out);
        $this->assertStringContainsString('color:red', $out);
    }
}
