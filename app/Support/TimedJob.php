<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Lets page views start small timed jobs once, even when several visitors arrive at the same moment. */
final class TimedJob
{
    private const DAY = 86400;

    /**
     * True for one caller when the job is due, and sets its next time. $setting holds that time.
     * Costs no query unless the job is due.
     */
    public static function claim(string $setting, int $every): bool
    {
        // Far ahead means the server's clock was wrong when it was saved. The spare day is for sites on
        // two servers whose clocks differ a little: both would run the job otherwise.
        $due = (int) Cms::setting($setting, 0);
        if ($due > now()->getTimestamp() && $due <= now()->getTimestamp() + $every + self::DAY) {
            return false;
        }

        // Each write is one statement, and only one of two callers changes the row.
        $seen = Cms::setting($setting);
        $next = ['value' => (string) (now()->getTimestamp() + $every), 'group' => 'technical', 'updated_at' => now()];
        $table = DB::table('settings');
        $claimed = $seen === null
            ? $table->insertOrIgnore($next + ['key' => $setting, 'created_at' => now()])
            : $table->where('key', $setting)->where('value', $seen)->update($next);
        Cms::flushMemoryCache();

        return $claimed === 1;
    }

    public static function runAgainIn(string $setting, int $seconds): void
    {
        Cms::setSetting($setting, (string) (now()->getTimestamp() + $seconds), 'technical');
    }
}
