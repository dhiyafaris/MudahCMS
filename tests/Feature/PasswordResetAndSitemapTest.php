<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetAndSitemapTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    private function turnEmailOn(): void
    {
        NotificationService::saveConfig(['notify_email_mode' => 'cpanel', 'notify_email_to' => 'owner@example.com']);
        Cms::flushMemoryCache();
        Mail::fake();
    }

    public function test_forgot_password_is_hidden_while_site_email_is_off(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee(__('cms.auth.forgot_link'));
        $this->get(route('password.request'))->assertNotFound();
        $this->post(route('password.email'), ['email' => $this->editor->email])->assertNotFound();
    }

    public function test_reset_link_request_gives_the_same_answer_for_any_email(): void
    {
        $this->turnEmailOn();
        $this->get(route('login'))->assertOk()->assertSee(__('cms.auth.forgot_link'));
        $this->get(route('password.request'))->assertOk()->assertSee(__('cms.auth.send_reset_link'));

        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertRedirect(route('password.request'))->assertSessionHas('status', __('cms.auth.reset_link_sent'));
        $this->from(route('password.request'))->post(route('password.email'), ['email' => $this->editor->email])
            ->assertRedirect(route('password.request'))->assertSessionHas('status', __('cms.auth.reset_link_sent'));

        $this->assertSame(1, DB::table('password_reset_tokens')->count());
        $this->assertTrue(SecurityLog::where('event', 'password_reset_requested')->exists());

        // Inactive accounts get no link.
        $this->editor->forceFill(['is_active' => false])->save();
        DB::table('password_reset_tokens')->delete();
        $this->post(route('password.email'), ['email' => $this->editor->email]);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_reset_changes_the_password_once_and_does_not_sign_in(): void
    {
        $this->turnEmailOn();
        $token = Password::broker()->createToken($this->editor);
        $oldRemember = $this->editor->getRememberToken();

        $this->get(route('password.reset', ['token' => $token, 'email' => $this->editor->email]))->assertOk();

        // Weak passwords are refused.
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $this->editor->email,
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('password');

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $this->editor->email,
            'password' => 'NewSecret2026', 'password_confirmation' => 'NewSecret2026',
        ])->assertRedirect(route('login'))->assertSessionHas('status', __('cms.auth.reset_done'));

        $this->assertGuest();
        $this->editor->refresh();
        $this->assertTrue(Hash::check('NewSecret2026', $this->editor->password));
        $this->assertNotSame($oldRemember, $this->editor->getRememberToken());
        $this->assertTrue(SecurityLog::where('event', 'password_reset')->exists());

        // The link works only once.
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $this->editor->email,
            'password' => 'Another2026x', 'password_confirmation' => 'Another2026x',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('NewSecret2026', $this->editor->fresh()->password));
    }

    public function test_cli_reset_works_without_email(): void
    {
        $this->artisan('cms:reset-password', ['email' => $this->editor->email])
            ->expectsQuestion('New password (at least 8 characters, letters and numbers)', 'CliSecret2026')
            ->expectsQuestion('Type it again', 'CliSecret2026')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('CliSecret2026', $this->editor->fresh()->password));

        $this->artisan('cms:reset-password', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_sitemap_lists_published_content_only(): void
    {
        $draft = Page::query()->create(['title' => 'Secret Draft', 'slug' => 'secret-draft', 'status' => Page::STATUS_DRAFT]);
        $post = Post::query()->published()->firstOrFail();
        $draftPost = Post::query()->where('status', '!=', Post::STATUS_PUBLISHED)->first();

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<loc>'.route('home').'</loc>', $xml);
        $this->assertStringContainsString($post->publicUrl(), $xml);
        $this->assertStringNotContainsString($draft->slug, $xml);
        if ($draftPost) {
            $this->assertStringNotContainsString($draftPost->publicUrl(), $xml);
        }
        $this->assertStringNotContainsString('/admin', $xml);

        Cms::setSetting('module_blog', '0', 'modules');
        Cms::flushMemoryCache();
        $this->assertStringNotContainsString($post->publicUrl(), $this->get('/sitemap.xml')->getContent());
    }

    public function test_robots_txt_points_to_the_sitemap(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'), false)->assertDontSee('admin');
    }

    public function test_pages_carry_one_canonical_link(): void
    {
        $post = Post::query()->published()->firstOrFail();

        $html = $this->get('/'.Cms::blogSlug().'/'.$post->slug.'?utm_source=x')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="'.e($post->publicUrl()).'">', $html);

        $home = $this->get('/?category=News')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.e(url('/')).'">', $home);
    }
}
