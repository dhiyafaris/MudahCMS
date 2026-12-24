<?php

namespace Tests\Feature;

use App\Models\AiApiToken;
use App\Models\Post;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\NotificationService;
use App\Support\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Problems found by the last full check before v1.1.8. */
class FourthReleaseCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $slug = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
    }

    protected function tearDown(): void
    {
        if ($this->slug !== '') {
            File::deleteDirectory(base_path('themes/'.$this->slug));
            File::deleteDirectory(public_path('theme-assets/'.$this->slug));
        }
        parent::tearDown();
    }

    public function test_an_ai_token_needs_the_password_and_is_logged_and_reported(): void
    {
        $outbox = $this->outbox();
        $form = ['token_name' => 'Cursor', 'allow_publish' => '1', 'expires_in' => 'never'];

        foreach ([[], ['current_password' => 'wrong'], ['current_password' => ['password']]] as $password) {
            $this->actingAs($this->admin)->post(route('admin.ai-themes.tokens.create'), $form + $password)
                ->assertSessionHasErrors('current_password');
        }
        $this->assertSame(0, AiApiToken::count());
        $this->assertNull(session()->getOldInput('current_password'));

        $this->actingAs($this->admin)->post(route('admin.ai-themes.tokens.create'), $form + ['current_password' => 'password'])
            ->assertSessionHasNoErrors()->assertSessionHas('new_ai_token');

        $plain = (string) session('new_ai_token');
        $log = SecurityLog::where('event', 'ai_token_created')->firstOrFail();
        $this->assertStringContainsString('themes:publish', $log->details);
        $mail = $outbox->messages()->map(fn ($sent) => $sent->getOriginalMessage()->getTextBody())->implode("\n");
        $this->assertStringContainsString('"Cursor"', $mail);
        $this->assertStringNotContainsString($plain, $log->details.$mail);
    }

    /** @return array<string, array{string}> */
    public static function newPasswordWays(): array
    {
        return ['my account' => ['profile'], 'users' => ['users'], 'reset link' => ['link'], 'command' => ['command'], 'installing again' => ['install'], 'other devices' => ['devices']];
    }

    #[DataProvider('newPasswordWays')]
    public function test_a_new_password_cancels_the_ai_tokens_of_that_account_only(string $way): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com', 'password' => 'password', 'role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $plain = AiApiToken::issue($owner, 'Mine')['plain_text'];
        $other = AiApiToken::issue(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]), 'Theirs')['plain_text'];
        $this->withToken($plain)->getJson('/api/ai/v1/theme-spec')->assertOk();
        $new = ['password' => 'Fresh-pass-123', 'password_confirmation' => 'Fresh-pass-123'];

        match ($way) {
            'profile' => $this->actingAs($owner)->put(route('admin.profile.update'), ['name' => 'Owner', 'email' => $owner->email, 'current_password' => 'password'] + $new)->assertSessionHasNoErrors(),
            'users' => $this->actingAs($this->admin)->put(route('admin.users.update', $owner), ['name' => 'Owner', 'email' => $owner->email, 'role' => $owner->role, 'is_active' => '1', 'current_password' => 'password'] + $new)->assertSessionHasNoErrors(),
            'link' => $this->resetByLink($owner, $new),
            'command' => $this->artisan('cms:reset-password', ['email' => $owner->email, '--no-interaction' => true])->assertSuccessful()->run(),
            'install' => $this->artisan('cms:install', ['--no-interaction' => true, '--force' => true, '--admin-email' => $owner->email, '--admin-password' => 'Fresh-pass-123'])->assertSuccessful()->run(),
            'devices' => $this->actingAs($owner)->post(route('admin.profile.logout-other-devices'), ['session_password' => 'password'])->assertSessionHasNoErrors(),
        };

        $this->withToken($plain)->getJson('/api/ai/v1/theme-spec')->assertUnauthorized();
        $this->withToken($other)->getJson('/api/ai/v1/theme-spec')->assertOk();
    }

    public function test_changing_only_the_name_keeps_the_ai_tokens(): void
    {
        $plain = AiApiToken::issue($this->admin, 'Mine')['plain_text'];
        $this->actingAs($this->admin)->get(route('admin.profile.edit'))->assertSee(__('cms.security.ai_tokens_will_end'));
        $this->actingAs($this->admin)->put(route('admin.profile.update'), ['name' => 'New Name', 'email' => $this->admin->email])
            ->assertSessionHas('success', __('cms.profile.updated'));

        $this->withToken($plain)->getJson('/api/ai/v1/theme-spec')->assertOk();
    }

    public function test_starttls_is_required_when_chosen(): void
    {
        foreach ([['smtp.invalid', 'tls', true], ['localhost', 'tls', false], ['smtp.invalid', 'none', false]] as [$host, $encryption, $isRequired]) {
            NotificationService::saveConfig(['notify_email_mode' => 'smtp', 'notify_email_to' => 'owner@example.com', 'notify_smtp_host' => $host, 'notify_smtp_port' => '1', 'notify_smtp_encryption' => $encryption]);
            Cms::flushMemoryCache();
            NotificationService::sendTestEmail();
            $this->assertSame($isRequired, Mail::mailer('mudah_dynamic')->getSymfonyTransport()->isTlsRequired(), $host.' '.$encryption);
        }
    }

    public function test_visitors_get_the_page_when_theme_files_cannot_be_copied(): void
    {
        $public = $this->activeThemeCopy();
        touch(base_path('themes/'.$this->slug.'/assets/css/style.css'), time() + 60);
        // A folder where the file should go: neither the old nor the new way of copying can write there.
        File::makeDirectory($public.'/.copying');
        File::delete($public.'/css/style.css');
        File::makeDirectory($public.'/css/style.css');

        $this->get('/')->assertOk()->assertSee('theme-assets/'.$this->slug.'/css/style.css', false);
        $this->get('/')->assertOk();
    }

    public function test_theme_files_copied_half_way_are_finished_later(): void
    {
        $public = $this->activeThemeCopy();
        $source = base_path('themes/'.$this->slug.'/assets');
        $names = array_map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()), File::allFiles($source));
        $blocked = $public.'/'.end($names);
        File::delete($blocked);
        File::makeDirectory($blocked);
        File::append($source.'/css/style.css', "\n.new{color:red}");
        touch($source.'/css/style.css', time() + 60);

        $this->get('/')->assertOk();
        $this->assertFileExists($public.'/.copying');
        touch($public.'/css/style.css', time() + 120);

        File::deleteDirectory($blocked);
        $this->get('/')->assertOk();
        $this->assertFileDoesNotExist($blocked, 'The next try waits a minute.');

        $this->travel(61)->seconds();
        $this->get('/')->assertOk();
        $this->assertFileDoesNotExist($public.'/.copying');
        foreach ($names as $name) {
            $this->assertFileEquals($source.'/'.$name, $public.'/'.$name);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function untidyHtml(): array
    {
        return [
            'one closing tag too many' => ['<p>one</p></div><p>two</p>', '<p>one</p><p>two</p>'],
            'several too many' => ['<div><p>one</p></div></div></div><p>two</p></div>three', '<div><p>one</p></div><p>two</p>three'],
            'a whole page pasted in' => ['<!DOCTYPE html><html lang="en"><body class="a>b"><p>one</p></body></html><p>two</p>', '<p>one</p><p>two</p>'],
            'an unclosed comment' => ['<p>one</p><!-- note --><!--<p>two</p>', '<p>one</p> <p>two</p>'],
            'text between Word comments' => ['<p>one</p><!--[if !mso]><!--><p>two</p><!--<![endif]--><p>three</p>', '<p>one</p><p>two</p><p>three</p>'],
            'a comment that hides a form' => ['<p>one</p><!--><form action="/x"><input></form><img src=x onerror=alert(1)>--><p>two</p>', '<p>one</p><img>--&gt;<p>two</p>'],
            'still cleaned after the extra tag' => ['<p>one</p></div><script>x</script><p onclick="x">two</p>', '<p>one</p><p>two</p>'],
            'escaped tags are text' => ['<p>&lt;!-- &lt;/body&gt; é</p>', '<p>&lt;!-- &lt;/body&gt; é</p>'],
        ];
    }

    #[DataProvider('untidyHtml')]
    public function test_untidy_html_keeps_its_text_and_is_still_cleaned(string $html, string $expected): void
    {
        $this->actingAs($this->admin)->post(route('admin.posts.store'), ['title' => 'Untidy', 'slug' => 'untidy', 'body' => $html, 'status' => 'published'])
            ->assertSessionHasNoErrors();
        $body = Post::where('slug', 'untidy')->firstOrFail()->body;
        $this->assertSame($expected, $body);
        $this->assertSame($expected, HtmlSanitizer::sanitize($body));
    }

    public function test_an_extra_closing_tag_does_not_hide_the_rest_of_an_add_on(): void
    {
        $this->assertSame('<section>one</section><p>two</p>', HtmlSanitizer::sanitizeAddonHtml('<section>one</section></div><!-- x --><p>two</p>'));
    }

    private function activeThemeCopy(): string
    {
        $this->slug = 'copy-check-'.strtolower(Str::random(8));
        $this->assertTrue(ThemeManager::duplicate('starter', $this->slug, 'Copy check')['ok']);
        Cms::setSetting('active_theme', $this->slug, 'theme');
        Cms::flushMemoryCache();
        $this->get('/')->assertOk()->assertSee('theme-assets/'.$this->slug.'/css/style.css', false);

        return public_path('theme-assets/'.$this->slug);
    }

    /** @param  array<string, string>  $new */
    private function resetByLink(User $user, array $new): void
    {
        $this->outbox();
        $token = Password::broker()->createToken($user);
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email] + $new)->assertSessionHasNoErrors();
    }

    private function outbox(): ArrayTransport
    {
        NotificationService::saveConfig(['notify_email_mode' => 'cpanel', 'notify_email_to' => 'owner@example.com']);
        Cms::flushMemoryCache();
        $outbox = new ArrayTransport;
        Mail::extend('sendmail', fn () => $outbox);

        return $outbox;
    }
}
