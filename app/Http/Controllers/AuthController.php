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

    /** Failed sign-ins allowed per account from all IPs together, so spreading guesses across IPs doesn't help. */
    private const MAX_ACCOUNT_ATTEMPTS = 10;

    /** Remembers that this browser has signed in to an account before (see login()). */
    private const DEVICE_COOKIE = 'mudah_known_device';

    /** Wrong 2FA codes allowed per account (all IPs) before the challenge locks for 10 minutes. */
    private const MAX_2FA_ATTEMPTS = 5;

    private const CHALLENGE_TTL_SECONDS = 600;

    /** Lifts the per-account sign-in lock (after the owner proves who they are with a password reset). */
    public static function clearAccountLock(string $email): void
    {
        RateLimiter::clear('mudah-login-account:'.sha1(strtolower(trim($email))));
    }

    public function showLogin(): View
    {
        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($credentials['email']));
        $ip = (string) $request->ip();
        $throttleKey = 'mudah-login:'.sha1($email.'|'.$ip);
        $ipKey = 'mudah-login-ip:'.sha1($ip);
        $accountKey = 'mudah-login-account:'.sha1($email);

        // The account-wide lock stops guessing from many addresses, but it must not let a stranger
        // keep the owner out: a browser that has signed in to this account before skips it
        // (the cookie is encrypted, so it cannot be forged). Its own per-address limits still apply.
        $knownDevice = hash_equals(sha1($email), (string) $request->cookie(self::DEVICE_COOKIE, ''));
        $limits = [
            $throttleKey => self::MAX_LOGIN_ATTEMPTS,
            $ipKey => self::MAX_LOGIN_ATTEMPTS * 3,
            $accountKey => $knownDevice ? PHP_INT_MAX : self::MAX_ACCOUNT_ATTEMPTS,
        ];
        if (! self::countTry($limits)) {
            $seconds = max(array_map(RateLimiter::availableIn(...), array_keys($limits)));
            $minutes = max(1, (int) ceil($seconds / 60));

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => __('cms.security.login_locked', ['minutes' => $minutes])]);
        }

        $remember = $request->boolean('remember');

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();
        // Hash something even for unknown emails, so response time doesn't reveal which accounts exist.
        $passwordOk = Hash::check($credentials['password'], $user?->password ?? self::dummyHash());
        if (! $user || ! $passwordOk) {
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
                        __('cms.mail.alert_lockout'),
                        __('cms.mail.alert_lockout_body', ['email' => $email, 'ip' => $ip, 'attempts' => $attempts, 'minutes' => 15])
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

        // The password was right, so this try doesn't count as a wrong guess.
        foreach (array_keys($limits) as $key) {
            RateLimiter::decrement($key, self::LOCKOUT_SECONDS);
        }

        if (! $user->is_active) {
            SecurityLog::record('login_blocked_inactive', 'warning', $user, $email, 'Inactive account attempted sign-in.');

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => __('cms.auth.account_inactive')]);
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);
        cookie()->queue(self::DEVICE_COOKIE, sha1($email), 60 * 24 * 365);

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

        if ($expired = $this->expiredChallenge($request, $pending)) {
            return $expired;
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

        if ($expired = $this->expiredChallenge($request, $pending)) {
            return $expired;
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        // Keyed by account only: switching IP addresses doesn't buy more guesses.
        $otpThrottleKey = 'mudah-2fa:'.sha1((string) $pending['user_id']);

        if (! self::countTry([$otpThrottleKey => self::MAX_2FA_ATTEMPTS], 600)) {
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
            if ($secret !== '' && TotpService::verifyCodeOnce($secret, $input, 'login:'.$user->id)) {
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

        if ($expired = $this->expiredChallenge($request, $pending)) {
            return $expired;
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
        if (! $user || ! $user->is_active) {
            $request->session()->forget(['mudah_2fa_pending', 'mudah_2fa_otp']);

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

    /** A pending 2FA challenge is valid for 10 minutes, on every step (view, verify, resend). */
    private function expiredChallenge(Request $request, array $pending): ?RedirectResponse
    {
        if ((now()->timestamp - (int) ($pending['started_at'] ?? 0)) <= self::CHALLENGE_TTL_SECONDS) {
            return null;
        }

        $request->session()->forget(['mudah_2fa_pending', 'mudah_2fa_otp']);

        return redirect()->route('login')->withErrors(['email' => __('cms.security.challenge_expired')]);
    }

    /**
     * Counts a try before it is checked, so guesses sent at the same moment can't all slip through.
     * False when there were too many; a refused try is not counted against the other limits.
     *
     * @param  array<string, int>  $limits  key => tries allowed
     */
    private static function countTry(array $limits, int $seconds = self::LOCKOUT_SECONDS): bool
    {
        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return false;
            }
        }
        $allowed = true;
        foreach ($limits as $key => $max) {
            $allowed = RateLimiter::hit($key, $seconds) <= $max && $allowed;
        }

        return $allowed;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('mudah-cms-timing-equalizer');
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
