<?php

namespace App\Http\Middleware;

use App\Support\Update\NewVersionAlert;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets an ordinary page view start the daily check, since many sites have no cron job. */
class CheckForNewVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** Runs after the page was sent. */
    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethod('GET') && $response->getStatusCode() === 200) {
            NewVersionAlert::runIfDue();
        }
    }
}
