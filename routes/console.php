<?php

use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Backup\BackupManager;
use App\Support\Backup\OffsiteBackup;
use App\Support\Cms;
use App\Support\Update\NewVersionAlert;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Sites with a cron job (php artisan schedule:run) clean up on time; others clean up when an admin opens the dashboard or inbox.
Schedule::call(fn () => FormSubmission::pruneExpired(force: true))->daily()->name('cms-form-retention');
Schedule::call(fn () => BackupManager::runDailyIfDue())->hourly()->name('cms-auto-backup');
Schedule::call(fn () => OffsiteBackup::runDue(anyAddress: true))->hourly()->name('cms-offsite-backup');
Schedule::call(fn () => Order::releaseExpiredHolds())->hourly()->name('cms-shop-holds');
Schedule::call(fn () => Cms::clearExpiredCache())->daily()->name('cms-cache-cleanup');
Schedule::call(fn () => NewVersionAlert::runIfDue())->hourly()->name('cms-new-version');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cms:reset-admin-path', function () {
    Cms::setSetting('security_admin_path', 'admin', 'security');
    Cms::flushMemoryCache();
    $this->info('Admin login URL has been reset to default: /admin (and /login).');
})->purpose('Emergency reset of custom Admin URL back to /admin');

Artisan::command('cms:reset-2fa {email}', function (string $email) {
    $user = User::query()->where('email', strtolower(trim($email)))->first();
    if (! $user) {
        $this->error("User not found: {$email}");

        return 1;
    }
    $user->clearTwoFactor();
    SecurityLog::record('2fa_disabled', 'warning', $user, $user->email, '2FA reset via Artisan CLI.');
    $this->info("2FA disabled for {$user->email}.");

    return 0;
})->purpose('Emergency disable 2FA for a user account via CLI');
