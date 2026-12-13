<?php

namespace App\Http\Middleware;

use App\Support\Security\SecurityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When Super Admin enables "Require 2FA for All Accounts", redirects any authenticated
 * user without 2FA enabled straight to My Profile to complete 2FA setup.
 */
class EnsureTwoFactorSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! SecurityService::isTwoFactorRequired()) {
            return $next($request);
        }

        if ($user->hasTwoFactorEnabled()) {
            return $next($request);
        }

        // Allow access to Profile, 2FA setup routes, and Logout so user can complete setup cleanly
        if ($request->routeIs('admin.profile.*', 'admin.2fa.*', 'logout')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => __('cms.security.require_2fa_banner')], 403);
        }

        return redirect()
            ->to(route('admin.profile.edit').'#security-2fa')
            ->with('error', __('cms.security.require_2fa_banner'));
    }
}
