<?php

namespace Tests\Feature;

use App\Models\SecurityLog;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\Security\QrCodeSvg;
use App\Support\Security\SecurityService;
use App\Support\Security\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityHardeningAndTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
        $this->seed();
    }

    public function test_http_security_headers_are_applied_to_web_responses(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    }

    public function test_totp_2fa_setup_qr_generation_challenge_recovery_code_and_disable(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // 1. Start TOTP setup -> generates secret in session & renders local SVG QR code
        $this->actingAs($admin)->post('/admin/profile/2fa/totp/start', ['current_password' => 'password'])
            ->assertRedirect(route('admin.profile.edit').'#security-2fa');

        $secret = (string) session('mudah_2fa_setup_totp');
        $this->assertGreaterThanOrEqual(16, strlen($secret));

        $qrSvg = QrCodeSvg::render(TotpService::otpauthUri('Mudah CMS', $admin->email, $secret));
        $this->assertStringContainsString('<svg', $qrSvg);
        $this->assertStringContainsString('</svg>', $qrSvg);

        $this->actingAs($admin)->get('/admin/profile')
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee($secret);

        // 2. Wrong TOTP code rejected
        $this->actingAs($admin)->post('/admin/profile/2fa/totp/confirm', ['code' => '000000'])
            ->assertSessionHasErrors('two_factor_code');

        // 3. Valid TOTP code activates 2FA, encrypts secret, and flashes 8 recovery codes
        $validCode = TotpService::codeForTimestamp($secret);
        $confirmRes = $this->actingAs($admin)->post('/admin/profile/2fa/totp/confirm', ['code' => $validCode])
            ->assertRedirect(route('admin.profile.edit').'#security-2fa')
            ->assertSessionHas('two_factor_recovery_codes');

        $recoveryCodes = (array) session('two_factor_recovery_codes');
        $this->assertCount(8, $recoveryCodes);

        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactorEnabled());
        $this->assertSame('totp', $admin->two_factor_method);
        $this->assertNotSame($secret, $admin->two_factor_secret);
        $this->assertSame($secret, $admin->decryptedTwoFactorSecret());

        // 4. Logout & login again -> pauses at 2FA challenge instead of logging straight in
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/2fa');
        $this->assertGuest();

        // 5. Verify using valid TOTP code completes login
        $this->post('/2fa', ['code' => TotpService::codeForTimestamp($secret)])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);

        // 6. Verify single-use Recovery Code works once and cannot be reused
        $this->post('/logout');
        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/2fa');

        $firstRecovery = $recoveryCodes[0];
        $this->post('/2fa', ['code' => $firstRecovery])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->assertSame(7, $admin->fresh()->remainingRecoveryCodesCount());

        // Reusing burned recovery code MUST fail
        $this->post('/logout');
        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/2fa');
        $this->post('/2fa', ['code' => $firstRecovery])->assertSessionHasErrors('code');
        $this->assertGuest();

        // 7. Disable 2FA requires current password
        $this->actingAs($admin)->post('/admin/profile/2fa/disable', ['current_password' => 'WrongPassword!'])
            ->assertSessionHasErrors('current_password');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        $this->actingAs($admin)->post('/admin/profile/2fa/disable', ['current_password' => 'password'])
            ->assertSessionHas('success');
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_telegram_and_email_otp_2fa_and_mandatory_2fa_enforcement(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $editor = User::where('email', 'client@example.com')->firstOrFail();

        NotificationService::saveConfig([
            'notify_email_mode' => 'cpanel',
            'notify_email_to' => 'owner@example.com',
            'notify_telegram_enabled' => true,
            'notify_telegram_token' => '12345:TG_OTP_TOKEN',
            'notify_telegram_chat_id' => '99887766',
        ]);
        Cms::flushMemoryCache();

        Mail::fake();
        $capturedTelegramOtp = '';
        Http::fake([
            'api.telegram.org/*' => function ($request) use (&$capturedTelegramOtp) {
                if (preg_match('/Verification Code:\s*(\d{6})/', (string) ($request['text'] ?? ''), $m)) {
                    $capturedTelegramOtp = $m[1];
                }

                return Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200);
            },
        ]);

        // Super Admin activates Telegram OTP 2FA
        $this->actingAs($admin)->post('/admin/profile/2fa/otp/start', ['channel' => 'telegram', 'current_password' => 'password'])
            ->assertSessionHas('success');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $capturedTelegramOtp);

        $this->actingAs($admin)->post('/admin/profile/2fa/otp/confirm', ['code' => $capturedTelegramOtp])
            ->assertSessionHas('two_factor_recovery_codes');
        $this->assertSame('telegram', $admin->fresh()->two_factor_method);

        // Editor cannot enable Telegram OTP (Super Admin's bot), gets 403
        $this->actingAs($editor)->post('/admin/profile/2fa/otp/start', ['channel' => 'telegram', 'current_password' => 'password'])
            ->assertForbidden();

        // Super Admin enables "Require 2FA for All Accounts"
        Cms::setSetting('security_require_2fa', '1', 'security');
        Cms::flushMemoryCache();

        // Editor without 2FA is redirected to My Profile #security-2fa when accessing Dashboard
        $this->actingAs($editor)->get('/admin')
            ->assertRedirect(route('admin.profile.edit').'#security-2fa');

        // Super Admin with 2FA enabled can still access Dashboard freely
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_brute_force_lockout_sends_alert_and_records_security_audit_log(): void
    {
        NotificationService::saveConfig([
            'notify_telegram_enabled' => true,
            'notify_telegram_token' => '55555:ALERT_TOKEN',
            'notify_telegram_chat_id' => '11223344',
        ]);
        Cms::flushMemoryCache();

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]], 200),
        ]);

        $email = 'admin@example.com';
        RateLimiter::clear('mudah-login:'.sha1($email.'|127.0.0.1'));
        RateLimiter::clear('mudah-login-ip:'.sha1('127.0.0.1'));

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', [
                'email' => $email,
                'password' => 'WrongPass'.$i,
            ])->assertSessionHasErrors('email');
        }

        // 6th attempt with even the REAL password is blocked by 15-min lockout!
        $this->post('/login', [
            'email' => $email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Audit log recorded login_failed + login_locked
        $this->assertDatabaseHas('security_logs', [
            'event' => 'login_locked',
            'severity' => 'danger',
            'user_email' => $email,
        ]);

        // Brute-force Telegram alert was sent to Super Admin
        Http::assertSent(fn ($req) => str_contains((string) ($req['text'] ?? ''), 'Brute-Force Login Lockout'));

        // Super Admin sees Audit Log in System & Backup and can clear it
        $admin = User::where('email', $email)->firstOrFail();
        $this->actingAs($admin)->get('/admin/system')
            ->assertOk()
            ->assertSee('login_locked');

        $this->actingAs($admin)->post('/admin/system/security-logs/clear')
            ->assertRedirect(route('admin.system.index').'#security-audit-log');
        $this->assertDatabaseHas('security_logs', ['event' => 'security_logs_cleared']);
    }

    public function test_custom_admin_path_validation_and_logout_other_devices(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        // Reserved paths rejected
        $this->assertNull(SecurityService::sanitizeAdminPrefix('login'));
        $this->assertNull(SecurityService::sanitizeAdminPrefix('install'));
        $this->assertNull(SecurityService::sanitizeAdminPrefix('api'));
        $this->assertSame('portal-rahsia', SecurityService::sanitizeAdminPrefix('/Portal-Rahsia/'));

        // Super Admin saves custom path and gets redirected to new URL
        $this->actingAs($admin)->put('/admin/settings', [
            'site_title' => 'Mudah Studio',
            'active_theme' => 'starter',
            'site_locale' => 'en',
            'security_settings_present' => '1',
            'security_admin_path' => 'portal-rahsia',
            'security_require_2fa' => '0',
            'security_alert_bruteforce' => '1',
        ])->assertRedirect(url('/portal-rahsia/settings').'#security-section');

        Cms::flushMemoryCache();
        $this->assertSame('portal-rahsia', SecurityService::resolveAdminPrefix());

        // Reset back to default via Artisan CLI command
        $this->artisan('cms:reset-admin-path')->assertExitCode(0);
        $this->assertSame('admin', SecurityService::resolveAdminPrefix());

        // Log Out All Other Devices requires current password and logs audit entry
        $this->actingAs($admin)->post('/admin/profile/logout-other-devices', [
            'session_password' => 'password',
        ])->assertRedirect(route('admin.profile.edit').'#security-sessions')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('security_logs', [
            'event' => 'sessions_revoked',
            'user_id' => $admin->id,
        ]);
    }
}
