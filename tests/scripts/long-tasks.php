<?php

// Makes and sends a full backup, and smaller image copies with functions turned off for real
// (php -d disable_functions=...), all inside a folder of the test. Used by LongTaskTest.
use App\Models\Media;
use App\Support\Backup\FullBackup;
use App\Support\ImageVariants;
use App\Support\LongTask;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
// Windows drops the empty DB_URL the test passes, and one in .env would win over the test's own database.
$_ENV['DB_URL'] = $_SERVER['DB_URL'] = '';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->useStoragePath(getenv('TEST_FOLDER').'/storage');
$app->usePublicPath((string) getenv('TEST_FOLDER'));
$app->make(Kernel::class)->bootstrap();

LongTask::allowToFinish(60);
$backup = FullBackup::build();
$size = filesize($backup);
ob_start(null, 0, PHP_OUTPUT_HANDLER_STDFLAGS);
LongTask::sendAndDelete($backup, 'backup.zip', 'application/zip')->sendContent();
$sent = strlen((string) ob_get_clean());
echo json_encode([
    'off' => ! function_exists('set_time_limit') && ! function_exists('ignore_user_abort'),
    'backup' => $size > 0 && $sent === $size && ! file_exists($backup),
    'copies' => ImageVariants::generate(new Media(['path' => 'photo.png'])),
]);
