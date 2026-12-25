<?php

namespace App\Providers;

use App\Support\Cms;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use PDOException;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // One visitor may place a few orders a minute and 20 an hour: enough for real buyers,
        // too few to hold a whole shop's stock with fake orders.
        RateLimiter::for('shop-checkout', fn (Request $request) => [
            Limit::perMinute(5)->by('checkout-m|'.$request->ip()),
            Limit::perHour(20)->by('checkout-h|'.$request->ip()),
        ]);

        // Unless SESSION_SECURE_COOKIE says otherwise, a site served over HTTPS marks its session
        // cookie Secure, so it is never sent over plain HTTP.
        if (config('session.secure') === null && ! $this->app->runningInConsole() && request()->isSecure()) {
            config(['session.secure' => true]);
        }

        Paginator::defaultView('cms.pagination');
        Paginator::defaultSimpleView('cms.pagination');

        // SQLite makes a save wait for another one (busy_timeout below), but not inside a transaction that has
        // already read something: that fails at once with "database is locked". So every transaction takes its
        // turn first. The update matches nothing; it only waits for the lock.
        Event::listen(function (TransactionBeginning $event): void {
            if ($event->connection->getDriverName() !== 'sqlite' || $event->connection->transactionLevel() !== 1) {
                return;
            }
            try {
                $event->connection->getPdo()->exec('update "settings" set "value" = "value" where 0');
            } catch (PDOException $e) {
                // Before the first migration there is no such table, and nothing to wait for either.
                if (! str_contains($e->getMessage(), 'no such table')) {
                    $event->connection->rollBack();
                    throw $e;
                }
            }
        });

        // Configure SQLite pragmas for concurrency and relational integrity
        try {
            if (config('database.default') === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
                DB::statement('PRAGMA busy_timeout = 5000');
            }
        } catch (Throwable) {
            // Database may not be initialized yet (e.g., before first migration)
        }

        // Apply active theme view namespace (themes/<active_theme>/views)
        $themesRoot = rtrim((string) config('cms.themes_path', base_path('themes')), '/');
        $activeTheme = 'starter';

        try {
            $activeTheme = Cms::activeTheme();

            $locale = (string) Cms::setting('site_locale', config('app.locale', 'en'));
            if (array_key_exists($locale, config('cms.locales', ['en' => 'English']))) {
                App::setLocale($locale);
            }
        } catch (Throwable) {
            $activeTheme = (string) config('cms.default_theme', 'starter');
        }

        $viewPaths = [];
        $activePath = $themesRoot.'/'.$activeTheme.'/views';
        if (File::isDirectory($activePath)) {
            $viewPaths[] = $activePath;
        }
        $starterPath = $themesRoot.'/starter/views';
        if ($activePath !== $starterPath && File::isDirectory($starterPath)) {
            $viewPaths[] = $starterPath;
        }

        if ($viewPaths !== []) {
            View::addNamespace('theme', $viewPaths);
        }

        View::composer('theme::*', function ($view) {
            $view->with('cmsNavPages', Cms::navPages());
        });
    }
}
