<?php

namespace App\Http\Middleware;

use App\Models\Order;
use App\Support\Backup\BackupManager;
use App\Support\Backup\OffsiteBackup;
use App\Support\LongTask;
use App\Support\Trash;
use App\Support\Update\NewVersionAlert;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets ordinary page views start small timed jobs, since many sites have no cron job. */
class RunDueChores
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
            Order::releaseExpiredHoldsIfDue();
            BackupManager::runFromVisit();
            Trash::clearOldIfDue();
            // Someone waiting in the admin panel is fine; a visitor should never wait for an upload.
            if (LongTask::canRunAfterPage() || $request->routeIs('admin.*')) {
                OffsiteBackup::runDue();
            }
        }
    }
}
