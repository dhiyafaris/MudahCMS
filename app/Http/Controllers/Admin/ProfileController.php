<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiToken;
use App\Models\SecurityLog;
use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\Security\PasswordCheck;
use App\Support\Security\PasswordPolicy;
use App\Support\Security\QrCodeSvg;
use App\Support\Security\SecurityService;
use App\Support\Security\SessionList;
use App\Support\Security\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $notifyCfg = NotificationService::configSummary();

        $pendingTotpSecret = (string) $request->session()->get('mudah_2fa_setup_totp', '');
        $pendingTotpQrSvg = '';
        if ($pendingTotpSecret !== '') {
            $issuer = (string) Cms::setting('site_title', 'Mudah CMS');
            $uri = TotpService::otpauthUri($issuer, $user->email, $pendingTotpSecret);
            $pendingTotpQrSvg = QrCodeSvg::render($uri, 196);
        }

        $pendingOtp = $request->session()->get('mudah_2fa_setup_otp');
        $pendingOtpChannel = (is_array($pendingOtp) && (int) ($pendingOtp['expires_at'] ?? 0) >= now()->timestamp)
            ? (string) ($pendingOtp['channel'] ?? '')
            : '';

        return view('admin.profile.edit', [
            'user' => $user,
            'hasTwoFactorSchema' => SecurityService::hasTwoFactorSchema(),
            'twoFactorRequired' => SecurityService::isTwoFactorRequired(),
            'pendingTotpSecret' => $pendingTotpSecret,
            'pendingTotpQrSvg' => $pendingTotpQrSvg,
            'pendingOtpChannel' => $pendingOtpChannel,
            'canUseEmailOtp' => $notifyCfg['email_mode'] !== NotificationService::EMAIL_MODE_OFF,
            'canUseTelegramOtp' => $user->isSuperAdmin() && $notifyCfg['has_telegram_token'] && trim((string) $notifyCfg['telegram_chat_id']) !== '',
            'remainingRecoveryCodes' => $user->remainingRecoveryCodesCount(),
            'sessionsAvailable' => SessionList::available(),
            'hasAiTokens' => AiApiToken::activeFor($user)->exists(),
            'sessions' => SessionList::forUser($user, $request->session()->getId()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'required_with:password', 'string'],
            'password' => ['nullable', ...PasswordPolicy::rules()],
        ]);

        // Email is a sign-in and 2FA channel, so changing it needs the password like a password change.
        $emailChanged = strtolower(trim($validated['email'])) !== strtolower((string) $user->email);
        if ($emailChanged && empty($validated['current_password'])) {
            return back()
                ->withInput($request->except(['current_password', 'password', 'password_confirmation']))
                ->withErrors(['current_password' => __('cms.security.email_change_needs_password')]);
        }

        if (($emailChanged || ! empty($validated['password']))
            && $error = PasswordCheck::error($user, (string) $validated['current_password'])) {
            return back()
                ->withInput($request->except(['current_password', 'password', 'password_confirmation']))
                ->withErrors(['current_password' => $error]);
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        $passwordChanged = false;
        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
            $passwordChanged = true;
        }

        $oldEmail = (string) $user->email;
        $endedTokens = DB::transaction(function () use ($user, $updateData, $passwordChanged): int {
            $user->update($updateData);

            return $passwordChanged ? AiApiToken::revokeAllFor($user) : 0;
        });

        if ($emailChanged) {
            SecurityLog::record('email_changed', 'warning', $user, $user->email, "Account email changed from {$oldEmail}.");
        }
        if ($passwordChanged) {
            SecurityLog::record('password_changed', 'warning', $user, $user->email, 'Account password updated.'.($endedTokens > 0 ? " AI access tokens cancelled: {$endedTokens}." : ''));
        }

        return redirect()
            ->route('admin.profile.edit')
            ->with('success', __('cms.profile.updated').self::endedTokensNote($endedTokens));
    }

    public function logoutOtherDevices(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'session_password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if ($error = PasswordCheck::error($user, $validated['session_password'])) {
            return redirect()
                ->to(route('admin.profile.edit').'#security-sessions')
                ->withErrors(['session_password' => $error]);
        }

        Auth::logoutOtherDevices($validated['session_password']);
        $endedTokens = AiApiToken::revokeAllFor($user);
        SecurityLog::record('sessions_revoked', 'warning', $user, $user->email, 'Logged out all other browser sessions.'.($endedTokens > 0 ? " AI access tokens cancelled: {$endedTokens}." : ''));

        return redirect()
            ->to(route('admin.profile.edit').'#security-sessions')
            ->with('success', __('cms.security.other_devices_logged_out').self::endedTokensNote($endedTokens));
    }

    private static function endedTokensNote(int $ended): string
    {
        return $ended > 0 ? ' '.__('cms.security.ai_tokens_ended') : '';
    }

    public function endSession(Request $request, string $session): RedirectResponse
    {
        $user = $request->user();
        if (SessionList::endOne($user, $session, $request->session()->getId())) {
            SecurityLog::record('session_ended', 'info', $user, $user->email, 'Signed out one other device.');
        }

        return redirect()
            ->to(route('admin.profile.edit').'#security-sessions')
            ->with('success', __('cms.security.device_signed_out'));
    }
}
