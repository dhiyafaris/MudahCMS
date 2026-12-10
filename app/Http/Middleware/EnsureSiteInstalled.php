<?php

namespace App\Http\Middleware;

use App\Support\SiteMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirects uninitialized installations to the first-run Web Setup Wizard (/install).
 */
class EnsureSiteInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('install', 'install/*', 'up', 'cms-assets/*')) {
            return $next($request);
        }

        if (! SiteMode::isSetupCompleted()) {
            return redirect()->route('install.show');
        }

        return $next($request);
    }
}
