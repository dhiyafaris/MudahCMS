<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Some hosts turn these PHP functions off, and calling one that is off stops the whole task. */
final class LongTask
{
    public static function allow(int $seconds): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit($seconds);
        }
    }

    /** False where a visitor would have to wait for work done after the page. Commands have no visitor. */
    public static function canRunAfterPage(): bool
    {
        return PHP_SAPI === 'cli' || function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    /** Also carries on when the person closes the page half-way. */
    public static function allowToFinish(int $seconds): void
    {
        self::allow($seconds);
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
    }

    /**
     * Sends a file as a download and then deletes it. Laravel's own download() stops when the host turns
     * ignore_user_abort off.
     */
    public static function sendAndDelete(string $path, string $name, string $type): StreamedResponse
    {
        return response()->streamDownload(function () use ($path): void {
            self::allowToFinish(300);
            // Where the host doesn't allow that, a cancelled download ends the task here: still delete the file.
            register_shutdown_function(fn () => @unlink($path));
            $file = fopen($path, 'rb');
            $out = fopen('php://output', 'wb');
            while (! feof($file) && ! connection_aborted()) {
                fwrite($out, (string) fread($file, 65536));
            }
            fclose($out);
            fclose($file);
            File::delete($path);
        }, $name, ['Content-Type' => $type, 'Content-Length' => (string) filesize($path)]);
    }
}
