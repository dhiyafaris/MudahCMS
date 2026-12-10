<?php

namespace App\Http\Controllers;

use App\Models\SecurityLog;
use App\Models\User;
use App\Support\NotificationService;
use App\Support\Security\SecurityService;
use App\Support\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900; // 15 minutes

    public function showLogin(): View
    {
        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($credentials['email']));
        $ip = (string) $request->ip();
        $throttleKey = 'mudah-login:'.sha1($email.'|'.$ip);
        $ipKey = 'mudah-login-ip:'.sha1($ip);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)
            || RateLimiter::tooManyAttempts($ipKey, self::MAX_LOGIN_ATTEMPTS * 3)) {
            $seconds = max(
                RateLimiter::availableIn($throttleKey),
                RateLimiter::availableIn($ipKey)
            );
            $minutes = max(1, (int) ceil($seconds / 60));

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => __('cms.security.login_locked', ['minutes' => $minutes])]);
        }

        $remember = $request->boolean('remember');

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);
            RateLimiter::hit($ipKey, self::LOCKOUT_SECONDS);

            $attempts = RateLimiter::attempts($throttleKey);
            if ($attempts >= self::MAX_LOGIN_ATTEMPTS) {
                SecurityLog::record(
                    'login_locked',
                    'danger',
                    $user,
                    $email,
                    "Account login locked for 15 minutes after {$attempts} failed attempts from IP {$ip}."
                );

                // Rate-limit brute-force alert notifications to once per 15 min per IP
                $alertCacheKey = 'mudah-bf-alert:'.sha1($ip);
                if (SecurityService::bruteForceAlertsEnabled() && Cache::add($alertCacheKey, true, self::LOCKOUT_SECONDS)) {
                    NotificationService::notifySecurityAlert(
                        'Brute-Force Login Lockout',
                        "Email targeted: {$email}\nSource IP: {$ip}\nFailed attempts: {$attempts}\nAction: Blocked for 15 minutes."
                    );
                }

                return back()
                    ->withInput($request->only('email', 'remember'))
                    ->withErrors(['email' => __('cms.security.login_locked', ['minutes' => 15])]);
            }

            SecurityLog::record('login_failed', 'warning', $user, $email, "Invalid credentials (attempt {$attempts}/".self::MAX_LOGIN_ATTEMPTS.').');

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => __('cms.auth.invalid_credentials')]);
        }

        if (! $user->is_active) {
            SecurityLog::record('login_blocked_inactive', 'warning', $user, $email, 'Inactive account attempted sign-in.');

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => __('cms.auth.account_inactive')]);
        }

        RateLimiter::clear($throttleKey);

        // If 2FA is active on this account, pause login and challenge for 2nd factor
        if (SecurityService::hasTwoFactorSchema() && $user->hasTwoFactorEnabled()) {
            $request->session()->put('mudah_2fa_pending', [
                'user_id' => $user->id,
                'remember' => $remember,
                'method' => (string) $user->two_factor_method,
                'started_at' => now()->timestamp,
            ]);

            if (in_array($user->two_factor_method, ['email', 'telegram'], true)) {
                $sent = $this->issueSessionOtp($request, $user, (string) $user->two_factor_method);
                if (! $sent['ok']) {
                    $request->session()->flash('error', __('cms.security.otp_send_failed', ['error' => $sent['error'] ?? 'Unknown error']));
                }
            }

            return redirect()->route('2fa.challenge');
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();

        SecurityLog::record('login_success', 'info', $user, $user->email, 'Signed in successfully.');

        return redirect()->intended(route('admin.dashboard'));
    }

    public function showTwoFactorChallenge(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get('mudah_2fa_pending');
        if (! is_array($pending) || empty($pending['user_id'])) {
            return redirect()->route('login');
        }

        // Expire pending challenge after 10 minutes
        if ((now()->timestamp - (int) ($pending['started_at'] ?? 0)) > 600) {
            $request->session()->forget(['mudah_2fa_pending', 'mudah_2fa_otp']);

            return redirect()->route('login')->withErrors(['email' => __('cms.security.challenge_expired')]);
        }

        return view('admin.auth.two-factor', [
            'method' => (string) ($pending['method'] ?? 'totp'),
        ]);
    }

    public function verifyTwoFactorChallenge(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('mudah_2fa_pending');
        if (! is_array($pending) || empty($pending['user_id'])) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $ip = (string) $request->ip();
        $otpThrottleKey = 'mudah-2fa:'.sha1(((string) $pending['user_id']).'|'.$ip);

        if (RateLimiter::tooManyAttempts($otpThrottleKey, 5)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($otpThrottleKey) / 60));

            return back()->withErrors(['code' => __('cms.security.login_locked', ['minutes' => $minutes])]);
        }

        /** @var User|null $user */
        $user = User::query()->find((int) $pending['user_id']);
        if (! $user || ! $user->is_active) {
            $request->session()->forget(['mudah_2fa_pending', 'mudah_2fa_otp']);

            return redirect()->route('login')->withErrors(['email' => __('cms.auth.account_inactive')]);
        }

        $input = trim($validated['code']);
        $method = (string) ($pending['method'] ?? $user->two_factor_method);
        $verified = false;
        $usedRecovery = false;

        if ($method === 'totp') {
            $secret = $user->decryptedTwoFactorSecret();
            if ($secret !== '' && TotpService::verifyCode($secret, $input, 1)) {
                $verified = true;
            }
        } elseif (in_array($method, ['email', 'telegram'], true)) {
            $otpData = $request->session()->get('mudah_2fa_otp');
            $cleanDigits = preg_replace('/\s+|-/', '', $input) ?? '';
            if (is_array($otpData)
                && (int) ($otpData['expires_at'] ?? 0) >= now()->timestamp
                && is_string($otpData['hash'] ?? null)
                && Hash::check($cleanDigits, $otpData['hash'])) {
                $verified = true;
            }
        }

        // Allow single-use Recovery Code fallback for ANY 2FA method
        if (! $verified && $user->consumeRecoveryCode($input)) {
            $verified = true;
            $usedRecovery = true;
        }

        if (! $verified) {
            RateLimiter::hit($otpThrottleKey, 600);
            SecurityLog::record('2fa_failed', 'warning', $user, $user->email, "Invalid 2FA verification code ({$method}).");

            return back()->withErrors(['code' => __('cms.security.invalid_2fa_code')]);
        }

        RateLimiter::clear($otpThrottleKey);
        $remember = ! empty($pending['remember']);
        $request->session()->forget(['mudah_2fa_pending', 'mudah_2fa_otp']);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        SecurityLog::record(
            $usedRecovery ? '2fa_recovery_used' : 'login_success',
            $usedRecovery ? 'warning' : 'info',
            $user,
            $user->email,
            $usedRecovery
                ? 'Signed in using a one-time 2FA recovery code.'
                : "Signed in with 2FA ({$method})."
        );

        return redirect()->intended(route('admin.dashboard'));
    }

    public function resendTwoFactorOtp(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('mudah_2fa_pending');
        if (! is_array($pending) || empty($pending['user_id'])) {
            return redirect()->route('login');
        }

        $method = (string) ($pending['method'] ?? '');
        if (! in_array($method, ['email', 'telegram'], true)) {
            return redirect()->route('2fa.challenge');
        }

        $resendKey = 'mudah-2fa-resend:'.sha1(((string) $pending['user_id']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($resendKey, 1)) {
            return back()->withErrors(['code' => __('cms.security.otp_resend_wait', ['seconds' => RateLimiter::availableIn($resendKey)])]);
        }

        /** @var User|null $user */
        $user = User::query()->find((int) $pending['user_id']);
        if (! $user) {
            return redirect()->route('login');
        }

        RateLimiter::hit($resendKey, 45);
        $sent = $this->issueSessionOtp($request, $user, $method);

        if (! $sent['ok']) {
            return back()->withErrors(['code' => __('cms.security.otp_send_failed', ['error' => $sent['error'] ?? 'Unknown error'])]);
        }

        return back()->with('success', __('cms.security.otp_resent'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user instanceof User) {
            SecurityLog::record('logout', 'info', $user, $user->email, 'Signed out.');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private function issueSessionOtp(Request $request, User $user, string $channel): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $request->session()->put('mudah_2fa_otp', [
            'hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5)->timestamp,
            'channel' => $channel,
        ]);

        return NotificationService::sendLoginOtp($user, $channel, $code);
    }
}
