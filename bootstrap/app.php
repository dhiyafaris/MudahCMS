<?php

use App\Http\Middleware\AuthenticateAiToken;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureAppKey;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSiteInstalled;
use App\Http\Middleware\EnsureTwoFactorSetup;
use App\Http\Middleware\LimitGuestInput;
use App\Http\Middleware\RunDueChores;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustConfiguredProxies;
use App\Support\Security\SecurityService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Runs before cookies are encrypted, so a missing key is created first.
        $middleware->prepend(EnsureAppKey::class);

        // Real visitor IPs behind Cloudflare / a proxy, only when TRUSTED_PROXIES says so.
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);

        $middleware->web(prepend: [
            EnsureSiteInstalled::class,
        ], append: [
            SecurityHeaders::class,
            RunDueChores::class,
        ]);

        $middleware->alias([
            'active' => EnsureActiveUser::class,
            'role' => EnsureRole::class,
            'ai.token' => AuthenticateAiToken::class,
            '2fa.setup' => EnsureTwoFactorSetup::class,
            'guest.input' => LimitGuestInput::class,
        ]);

        // The one-click updater hands the admin's browser Laravel's maintenance bypass cookie,
        // which Laravel checks before cookies are decrypted.
        $middleware->encryptCookies(except: ['laravel_maintenance', 'mc_backup_ready']);

        // Ends a session when the account's password changes elsewhere ("log out other devices" relies on it).
        $middleware->authenticateSessions();

        // Only send guests to the login page from admin URLs, so a custom admin path isn't revealed by /logout or /cms-api.
        $middleware->redirectGuestsTo(function (Request $request) {
            $prefix = SecurityService::resolveAdminPrefix();

            return $request->is($prefix, $prefix.'/*') ? route('login') : url('/');
        });
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Laravel leaves its own three password fields out of the session when a form is refused; these are ours.
        $exceptions->dontFlash([
            'admin_password', 'admin_password_confirmation', 'session_password',
            'notify_smtp_password', 'notify_telegram_token', 'ai_api_key', 'recovery_code',
        ]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('cms-api/*') || $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
