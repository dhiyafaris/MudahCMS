<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Support\NotificationService;
use App\Support\Security\SecurityService;
use App\Support\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/**
 * Per-user 2-Factor Authentication management in My Profile:
 * - TOTP Authenticator App (Google Authenticator / Authy / Apple Passwords)
 * - 6-Digit Email OTP or Telegram Bot OTP
 * - One-time Recovery Codes + Safe Password-Confirmed Disable
 */
class TwoFactorController extends Controller
{
    public function startTotp(Request $request): RedirectResponse
    {
        if (! SecurityService::hasTwoFactorSchema()) {
            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->with('error', __('cms.security.migrations_required'));
        }

        if ($failed = $this->requireCurrentPassword($request)) {
            return $failed;
        }

        $secret = TotpService::generateSecret();
        $request->session()->put('mudah_2fa_setup_totp', $secret);
        $request->session()->forget('mudah_2fa_setup_otp');

        return redirect()->to(route('admin.profile.edit').'#security-2fa');
    }

    public function confirmTotp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $secret = (string) $request->session()->get('mudah_2fa_setup_totp', '');
        if ($secret === '') {
            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->with('error', __('cms.security.setup_expired'));
        }

        if (! TotpService::verifyCodeOnce($secret, $validated['code'], 'setup:'.$request->user()->id)) {
            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->withErrors(['two_factor_code' => __('cms.security.invalid_2fa_code')]);
        }

        $user = $request->user();
        $recoveryCodes = TotpService::generateRecoveryCodes(8);

        $user->two_factor_method = 'totp';
        $user->two_factor_secret = Crypt::encryptString($secret);
        $user->storeRecoveryCodes($recoveryCodes);
        $user->two_factor_confirmed_at = now();
        $user->save();

        $request->session()->forget('mudah_2fa_setup_totp');

        SecurityLog::record('2fa_enabled', 'info', $user, $user->email, 'Enabled Authenticator App (TOTP) 2FA.');

        return redirect()->to(route('admin.profile.edit').'#security-2fa')
            ->with('success', __('cms.security.2fa_enabled_success'))
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    public function startOtp(Request $request): RedirectResponse
    {
        if (! SecurityService::hasTwoFactorSchema()) {
            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->with('error', __('cms.security.migrations_required'));
        }

        $validated = $request->validate([
            'channel' => ['required', 'in:email,telegram'],
        ]);

        if ($failed = $this->requireCurrentPassword($request)) {
            return $failed;
        }

        $user = $request->user();
        $channel = $validated['channel'];

        if ($channel === 'telegram' && ! $user->isSuperAdmin()) {
            abort(403);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sent = NotificationService::sendLoginOtp($user, $channel, $code);

        if (! $sent['ok']) {
            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->with('error', __('cms.security.otp_send_failed', ['error' => $sent['error'] ?? 'Unknown error']));
        }

        $request->session()->put('mudah_2fa_setup_otp', [
            'channel' => $channel,
            'hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
        $request->session()->forget('mudah_2fa_setup_totp');

        return redirect()->to(route('admin.profile.edit').'#security-2fa')
            ->with('success', __('cms.security.otp_setup_sent', ['channel' => strtoupper($channel)]));
    }

    public function confirmOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $setup = $request->session()->get('mudah_2fa_setup_otp');
        if (! is_array($setup) || (int) ($setup['expires_at'] ?? 0) < now()->timestamp) {
            $request->session()->forget('mudah_2fa_setup_otp');

            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->with('error', __('cms.security.setup_expired'));
        }

        $clean = preg_replace('/\s+|-/', '', trim($validated['code'])) ?? '';
        if (! is_string($setup['hash'] ?? null) || ! Hash::check($clean, $setup['hash'])) {
            return redirect()->to(route('admin.profile.edit').'#security-2fa')
                ->withErrors(['two_factor_code' => __('cms.security.invalid_2fa_code')]);
        }

        $user = $request->user();
        $channel = (string) $setup['channel'];
        $recoveryCodes = TotpService::generateRecoveryCodes(8);

        $user->two_factor_method = $channel;
        $user->two_factor_secret = null;
        $user->storeRecoveryCodes($recoveryCodes);
        $user->two_factor_confirmed_at = now();
        $user->save();

        $request->session()->forget('mudah_2fa_setup_otp');

        SecurityLog::record('2fa_enabled', 'info', $user, $user->email, 'Enabled '.strtoupper($channel).' OTP 2FA.');

        return redirect()->to(route('admin.profile.edit').'#security-2fa')
            ->with('success', __('cms.security.2fa_enabled_success'))
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        if ($failed = $this->requireCurrentPassword($request)) {
            return $failed;
        }

        $user = $request->user();

        $recoveryCodes = TotpService::generateRecoveryCodes(8);
        $user->storeRecoveryCodes($recoveryCodes);
        $user->save();

        SecurityLog::record('2fa_recovery_regenerated', 'info', $user, $user->email, 'Regenerated 2FA recovery codes.');

        return redirect()->to(route('admin.profile.edit').'#security-2fa')
            ->with('success', __('cms.security.recovery_regenerated'))
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    public function disable(Request $request): RedirectResponse
    {
        if ($failed = $this->requireCurrentPassword($request)) {
            return $failed;
        }

        $user = $request->user();

        $oldMethod = (string) $user->two_factor_method;
        $user->update([
            'two_factor_method' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $request->session()->forget(['mudah_2fa_setup_totp', 'mudah_2fa_setup_otp']);

        SecurityLog::record('2fa_disabled', 'warning', $user, $user->email, "Disabled 2FA ({$oldMethod}).");

        return redirect()->to(route('admin.profile.edit').'#security-2fa')
            ->with('success', __('cms.security.2fa_disabled_success'));
    }

    /**
     * Setting up or replacing 2FA needs the account password, so a hijacked
     * session alone can't swap in the attacker's authenticator.
     */
    private function requireCurrentPassword(Request $request): ?RedirectResponse
    {
        $password = (string) $request->input('current_password', '');
        if ($password !== '' && Hash::check($password, (string) $request->user()->password)) {
            return null;
        }

        return redirect()->to(route('admin.profile.edit').'#security-2fa')
            ->withErrors(['current_password' => __('cms.auth.invalid_credentials')]);
    }

    public function cancelSetup(Request $request): RedirectResponse
    {
        $request->session()->forget(['mudah_2fa_setup_totp', 'mudah_2fa_setup_otp']);

        return redirect()->to(route('admin.profile.edit').'#security-2fa');
    }
}
