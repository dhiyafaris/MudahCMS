<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Sites with a cron job (php artisan schedule:run) clean up on time; others clean up when an admin opens the dashboard or inbox.
Schedule::call(fn () => \App\Models\FormSubmission::pruneExpired(force: true))->daily()->name('cms-form-retention');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cms:reset-admin-path', function () {
    \App\Support\Cms::setSetting('security_admin_path', 'admin', 'security');
    \App\Support\Cms::flushMemoryCache();
    $this->info('Admin login URL has been reset to default: /admin (and /login).');
})->purpose('Emergency reset of custom Admin URL back to /admin');

Artisan::command('cms:reset-2fa {email}', function (string $email) {
    $user = \App\Models\User::query()->where('email', strtolower(trim($email)))->first();
    if (! $user) {
        $this->error("User not found: {$email}");

        return 1;
    }
    $user->update([
        'two_factor_method' => null,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ]);
    \App\Models\SecurityLog::record('2fa_disabled', 'warning', $user, $user->email, '2FA reset via Artisan CLI.');
    $this->info("2FA disabled for {$user->email}.");

    return 0;
})->purpose('Emergency disable 2FA for a user account via CLI');
