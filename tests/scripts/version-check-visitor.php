<?php

// One visitor, in a PHP process of its own: loads the app, waits for the start signal, then runs
// the daily jobs. Prints one line per Telegram message it sent. Used by NewVersionAlertTest and OffsiteBackupTest.
use App\Support\Backup\OffsiteBackup;
use App\Support\Cms;
use App\Support\Update\NewVersionAlert;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
// Windows drops the empty DB_URL the test passes, and one in .env would win over the test's own database.
$_ENV['DB_URL'] = $_SERVER['DB_URL'] = '';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$release = json_decode((string) getenv('TEST_RELEASE'), true);
Http::fake([
    'api.github.com/*' => Http::response($release),
    'api.telegram.org/*' => function () {
        usleep(800_000); // like a real one: the others arrive while this message is still going out
        echo "sent\n";

        return Http::response(['ok' => true]);
    },
]);
Cms::allSettings();
echo "ready\n";
fgets(STDIN);
NewVersionAlert::runIfDue();
OffsiteBackup::runDue();
