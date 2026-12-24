<?php

// One visitor, in a PHP process of its own: loads the app, waits for the start signal, then runs
// the daily version check. Prints one line per Telegram message it sent. Used by NewVersionAlertTest.
use App\Support\Cms;
use App\Support\Update\NewVersionAlert;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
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
