<?php

namespace Tests\Feature;

use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\Security\PasswordCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccountSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
        $this->admin->update(['password' => 'Right-Pass-123']);
        $this->saveNotifications(['notify_email_mode' => 'cpanel']);
    }

    /** @param  array<string, mixed>  $config */
    private function saveNotifications(array $config): void
    {
        NotificationService::saveConfig($config);
        Cms::flushMemoryCache();
    }

    public function test_changing_the_bank_account_and_the_contact_email_together_still_alerts_the_old_email(): void
    {
        Cms::setSetting('email', 'owner@example.com', 'contact');
        $outbox = new ArrayTransport;
        Mail::extend('sendmail', fn () => $outbox);
        // The old address first, through the settings from before the save, then the new one.
        $sentTo = fn (): array => $outbox->messages()->slice(-2)->flatMap(fn ($m) => array_map(fn ($a) => $a->getAddress(), $m->getEnvelope()->getRecipients()))->values()->all();

        $this->actingAs($this->editor)->put(route('admin.settings.update'), [
            'site_title' => 'Kedai', 'email' => 'thief@example.net', 'shop_bank_account' => '999988887777',
        ])->assertRedirect();

        $log = SecurityLog::where('event', 'payment_details_changed')->sole();
        $this->assertStringContainsString('owner@example.com', $log->details);
        $this->assertSame(['owner@example.com', 'thief@example.net'], $sentTo());

        // Changing only the email first, and the account later, warns the old address about the email too.
        $this->actingAs($this->editor)->put(route('admin.settings.update'), ['site_title' => 'Kedai', 'email' => 'second@example.net']);
        $this->assertSame(2, SecurityLog::where('event', 'payment_details_changed')->count());
        $this->assertSame(['thief@example.net', 'second@example.net'], $sentTo());
    }

    public function test_password_guesses_while_signed_in_are_limited_and_logged(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < PasswordCheck::MAX_WRONG; $i++) {
            $this->post(route('admin.2fa.disable'), ['current_password' => 'wrong'.$i])
                ->assertSessionHasErrors(['current_password' => __('cms.auth.invalid_credentials')]);
        }
        $this->assertSame(PasswordCheck::MAX_WRONG, SecurityLog::where('event', 'password_check_failed')->count());

        // Even the right password waits now, on every page that asks for it.
        $this->post(route('admin.2fa.disable'), ['current_password' => 'Right-Pass-123'])->assertSessionHasErrors('current_password');
        $this->post(route('admin.profile.logout-other-devices'), ['session_password' => 'Right-Pass-123'])->assertSessionHasErrors('session_password');
        $this->put(route('admin.profile.update'), ['name' => 'A', 'email' => 'new@example.com', 'current_password' => 'Right-Pass-123'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('admin@example.com', $this->admin->fresh()->email);
        $this->post(route('admin.system.update.start'), ['current_password' => 'Right-Pass-123'])->assertStatus(422);

        $this->travel(16)->minutes();
        $this->put(route('admin.profile.update'), ['name' => 'A', 'email' => 'new@example.com', 'current_password' => 'Right-Pass-123'])
            ->assertSessionHasNoErrors();
    }

    public function test_reset_links_wait_until_the_site_address_is_known(): void
    {
        Mail::fake();
        config(['app.url' => 'https://yourdomain.com']);
        $forged = ['HTTP_HOST' => 'evil.example.net'];

        $this->withServerVariables($forged)->post('http://evil.example.net/login/forgot', ['email' => $this->editor->email])->assertNotFound();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->withServerVariables($forged)->get('http://evil.example.net/login')->assertOk()->assertDontSee(__('cms.auth.forgot_link'));
        $this->actingAs($this->admin)->get('http://evil.example.net/admin/settings')->assertOk()->assertSee('APP_URL=');

        auth()->logout();
        config(['app.url' => 'https://kedai.example.com']);
        $this->withServerVariables($forged)->post('http://evil.example.net/login/forgot', ['email' => $this->editor->email])->assertRedirect();
        $this->assertSame(1, DB::table('password_reset_tokens')->count());
    }

    public function test_a_channel_still_used_for_sign_in_codes_cannot_be_switched_off(): void
    {
        $this->editor->forceFill(['two_factor_method' => 'email', 'two_factor_confirmed_at' => now()])->save();
        $form = ['site_title' => 'Kedai', 'active_theme' => Cms::activeTheme(), 'site_locale' => 'en', 'notifications_settings_present' => '1'];

        $this->actingAs($this->admin)->from(route('admin.settings.edit'))->followingRedirects()
            ->put(route('admin.settings.update'), $form + ['notify_email_mode' => 'off'])->assertSee('client@example.com. Ask them', false);
        Cms::flushMemoryCache();
        $this->assertTrue(NotificationService::emailEnabled());

        // Other changes still save, and so does switching off once nobody needs it.
        $this->put(route('admin.settings.update'), $form + ['notify_email_mode' => 'cpanel', 'notify_email_to' => 'a@example.com'])->assertSessionHasNoErrors();
        $this->editor->clearTwoFactor();
        $this->put(route('admin.settings.update'), $form + ['notify_email_mode' => 'off'])->assertSessionHasNoErrors();
        $this->assertFalse(NotificationService::emailEnabled());

        $this->saveNotifications(['notify_telegram_token' => '123:abc', 'notify_telegram_chat_id' => '42']);
        $this->admin->forceFill(['two_factor_method' => 'telegram', 'two_factor_confirmed_at' => now()])->save();
        $this->put(route('admin.settings.update'), $form + ['notify_telegram_chat_id' => ''])->assertSessionHasErrors('notify_email_mode');
        $this->put(route('admin.settings.update'), $form + ['notify_telegram_chat_id' => '42', 'notify_clear_telegram_token' => '1'])->assertSessionHasErrors('notify_email_mode');
        $this->put(route('admin.settings.update'), $form + ['notify_telegram_chat_id' => '42'])->assertSessionHasNoErrors();
    }

    public function test_every_limit_has_its_own_counter(): void
    {
        $limits = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^throttle:\d/', $middleware)) {
                    $limits[] = $middleware;
                }
            }
        }
        $names = array_map(fn ($m) => explode(',', $m)[2] ?? '', $limits);
        $this->assertNotContains('', $names, implode("\n", $limits));
        $names = array_diff($names, ['ai-api']); // one limit for the whole AI connection, on purpose
        $this->assertSame(count($names), count(array_unique($names)));

        for ($i = 0; $i < 12; $i++) {
            $this->get('/order/ORD-20260101-AAAA/'.str_repeat('a', 40));
        }
        $this->assertNotSame(429, $this->post(route('cms.forms.submit', 'contact-form'))->status());
    }
}
