<?php

namespace Tests\Feature;

use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\Security\PasswordPolicy;
use App\Support\Security\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SessionAndTwoFactorHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    private function enableTotp(User $user): string
    {
        $secret = TotpService::generateSecret();
        $user->forceFill([
            'two_factor_method' => 'totp',
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
        ]);
        $user->storeRecoveryCodes(['AAAA-BBBB']);
        $user->save();

        return $secret;
    }

    public function test_password_change_elsewhere_ends_this_session(): void
    {
        $this->actingAs($this->editor)->get('/admin')->assertOk();

        // Password changed from another device (or reset by a Super Admin).
        $this->editor->forceFill(['password' => 'New-Passw0rd-2026'])->save();

        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_two_factor_setup_needs_the_current_password(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/profile/2fa/totp/start')
            ->assertSessionHasErrors('current_password');
        $this->assertNull(session('mudah_2fa_setup_totp'));

        $this->actingAs($this->admin)
            ->post('/admin/profile/2fa/totp/start', ['current_password' => 'wrong-password-1'])
            ->assertSessionHasErrors('current_password');
        $this->assertNull(session('mudah_2fa_setup_totp'));
    }

    public function test_email_change_needs_the_current_password_and_is_logged(): void
    {
        $this->actingAs($this->editor)
            ->put('/admin/profile', ['name' => 'Client Editor', 'email' => 'attacker@evil.test'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('client@example.com', $this->editor->fresh()->email);

        $this->actingAs($this->editor)
            ->put('/admin/profile', ['name' => 'Client Editor', 'email' => 'client2@example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertSame('client2@example.com', $this->editor->fresh()->email);
        $this->assertTrue(SecurityLog::where('event', 'email_changed')->exists());
    }

    public function test_weak_passwords_are_rejected_everywhere(): void
    {
        foreach (['password', 'abcdefgh', '12345678', 'Password123', 'short1'] as $weak) {
            $this->assertTrue(PasswordPolicy::isWeak($weak), $weak);
        }
        $this->assertFalse(PasswordPolicy::isWeak('Kopi-Sentral-2026'));

        $this->actingAs($this->editor)
            ->put('/admin/profile', [
                'name' => 'Client Editor', 'email' => 'client@example.com', 'current_password' => 'password',
                'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_totp_code_cannot_be_reused_to_sign_in_twice(): void
    {
        $secret = $this->enableTotp($this->admin);
        $code = TotpService::codeForTimestamp($secret);

        $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'password']);
        $this->post(route('2fa.verify'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'));

        $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'password']);
        $this->post(route('2fa.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_expired_challenge_is_refused_on_submit(): void
    {
        $secret = $this->enableTotp($this->admin);

        $this->withSession(['mudah_2fa_pending' => [
            'user_id' => $this->admin->id,
            'remember' => false,
            'method' => 'totp',
            'started_at' => now()->subMinutes(11)->timestamp,
        ]])->post(route('2fa.verify'), ['code' => TotpService::codeForTimestamp($secret)])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_recovery_code_can_only_be_burned_once_by_concurrent_requests(): void
    {
        $this->enableTotp($this->admin);

        $first = User::find($this->admin->id);
        $second = User::find($this->admin->id);

        $this->assertTrue($first->consumeRecoveryCode('AAAA-BBBB'));
        $this->assertFalse($second->consumeRecoveryCode('AAAA-BBBB'));
        $this->assertSame(0, $this->admin->fresh()->remainingRecoveryCodesCount());
    }

    public function test_failed_logins_are_limited_per_account_across_ips(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->post(route('login.attempt'), ['email' => 'client@example.com', 'password' => 'wrong-guess-'.$i]);
        }

        // Even the right password from a brand-new IP is refused while the account is locked.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post(route('login.attempt'), ['email' => 'client@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inline_editor_api_requires_mandatory_two_factor(): void
    {
        Cms::setSetting('security_require_2fa', '1', 'security');
        Cms::flushMemoryCache();

        $this->actingAs($this->editor)->getJson('/cms-api/media')->assertForbidden();
    }

    public function test_guests_are_not_sent_to_the_login_page_from_public_urls(): void
    {
        $this->post('/logout')->assertRedirect(url('/'));
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_backup_needs_post_and_the_password(): void
    {
        $this->actingAs($this->admin)->get('/admin/system/backup')->assertStatus(405);

        $this->actingAs($this->admin)
            ->post('/admin/system/backup', ['current_password' => 'wrong-password-1'])
            ->assertSessionHasErrors('current_password');
    }

    public function test_user_role_and_password_changes_are_audited(): void
    {
        $this->actingAs($this->admin)->put(route('admin.users.update', $this->editor), [
            'name' => 'Client Editor',
            'email' => 'client@example.com',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => '1',
            'password' => 'Fresh-Passw0rd',
            'password_confirmation' => 'Fresh-Passw0rd',
        ])->assertRedirect(route('admin.users.index'));

        $log = SecurityLog::where('event', 'user_updated')->latest('id')->firstOrFail();
        $this->assertStringContainsString('role', $log->details);
        $this->assertStringContainsString('password reset', $log->details);
        $this->assertTrue(Hash::check('Fresh-Passw0rd', $this->editor->fresh()->password));
    }
}
