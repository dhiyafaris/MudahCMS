<?php

namespace App\Http\Controllers;

use App\Models\AiApiToken;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\Security\PasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

use function Illuminate\Support\defer;

/**
 * "Forgot password?" by email. Only offered when the site can send email (Settings > Notifications).
 * A reset never signs the user in: they log in again, with 2FA if it is on.
 */
class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        abort_unless(NotificationService::passwordResetAvailable(), 404);

        return view('admin.auth.forgot-password');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        abort_unless(NotificationService::passwordResetAvailable(), 404);

        $email = strtolower(trim((string) $request->validate(['email' => ['required', 'email', 'max:150']])['email']));
        $user = User::query()->where('email', $email)->first();
        $broker = Password::broker();

        // One link per account per minute (the broker's own throttle); inactive accounts get nothing.
        if ($user && $user->is_active && ! $broker->getRepository()->recentlyCreatedToken($user)) {
            $url = Cms::siteLink(fn () => route('password.reset', ['token' => $broker->createToken($user), 'email' => $user->email]));
            // Sent after the response, so a slow mail server cannot reveal which emails have accounts.
            defer(fn () => NotificationService::sendPasswordResetLink($user, $url));
            SecurityLog::record('password_reset_requested', 'info', $user, $user->email, 'Reset link sent by email.');
        }

        // The same answer whether or not the email has an account.
        return back()->with('status', __('cms.auth.reset_link_sent'));
    }

    public function showReset(Request $request, string $token): View
    {
        abort_unless(NotificationService::emailEnabled(), 404);

        return view('admin.auth.reset-password', [
            'token' => $token,
            'email' => cms_query('email'),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        abort_unless(NotificationService::emailEnabled(), 404);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', ...PasswordPolicy::rules()],
        ]);

        $resetUser = null;
        $status = Password::broker()->reset(
            [
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password) use (&$resetUser) {
                // A new password (and remember token) signs out every other session and "remember me" cookie.
                $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
                DB::transaction(function () use ($user): void {
                    $user->save();
                    AiApiToken::revokeAllFor($user);
                });
                $resetUser = $user;
            }
        );

        if ($status !== Password::PASSWORD_RESET || ! $resetUser instanceof User) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __('cms.auth.reset_link_invalid')]);
        }

        AuthController::clearAccountLock($resetUser->email);
        SecurityLog::record('password_reset', 'warning', $resetUser, $resetUser->email, 'Password changed with an email reset link.');
        if ($resetUser->isSuperAdmin()) {
            NotificationService::notifySecurityAlert(__('cms.mail.alert_password_reset'), __('cms.mail.alert_password_reset_body', ['email' => $resetUser->email, 'ip' => $request->ip()]));
        }

        return redirect()->route('login')->with('status', __('cms.auth.reset_done'));
    }
}
