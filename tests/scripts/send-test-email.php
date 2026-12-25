<?php

// Sends the test email in a PHP process of its own, so that functions a host may turn off can be
// turned off for real (php -d disable_functions=...). Used by HostMailTest.
use App\Support\Cms;
use App\Support\NotificationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
// Windows drops the empty DB_URL the test passes, and one in .env would win over the test's own database.
$_ENV['DB_URL'] = $_SERVER['DB_URL'] = '';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

Artisan::call('migrate', ['--force' => true]);
foreach (json_decode((string) getenv('TEST_SETTINGS'), true) as $key => $value) {
    Cms::setSetting($key, $value);
}
echo json_encode(NotificationService::sendTestEmail());
