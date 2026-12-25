<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class LongTaskTest extends TestCase
{
    /** Some hosts turn off set_time_limit and ignore_user_abort. Checked in a process that really has them off. */
    public function test_backups_and_image_copies_work_when_the_host_turns_functions_off(): void
    {
        $dir = storage_path('framework/testing/long-'.uniqid());
        File::ensureDirectoryExists($dir.'/storage/framework/views');
        (new PDO('sqlite:'.$dir.'/site.sqlite'))->exec('create table t (id integer)');
        imagepng(imagecreatetruecolor(1000, 500), $dir.'/photo.png');

        try {
            $process = proc_open([
                PHP_BINARY, '-d', 'disable_functions=set_time_limit,ignore_user_abort', base_path('tests/scripts/long-tasks.php'),
            ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path(), [
                'APP_KEY' => config('app.key'), 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $dir.'/site.sqlite',
                'CACHE_STORE' => 'array', 'TEST_FOLDER' => $dir,
            ] + getenv());
            $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
            proc_close($process);
            $this->assertSame(['off' => true, 'backup' => true, 'copies' => 2], json_decode($output, true), $output);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_nothing_calls_these_functions_directly(): void
    {
        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getFilename() !== 'LongTask.php') {
                $this->assertDoesNotMatchRegularExpression('/\b(set_time_limit|ignore_user_abort)\(/', $file->getContents(), $file->getRelativePathname());
            }
        }
    }
}
