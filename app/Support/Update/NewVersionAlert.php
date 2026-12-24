<?php

namespace App\Support\Update;

use App\Support\Cms;
use App\Support\NotificationService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tells the owner when a new Mudah CMS version is out: a notice on the dashboard, and one email or
 * Telegram message per version. Checked about once a day, with or without a cron job.
 */
class NewVersionAlert
{
    private const NEXT_CHECK = 'update_next_check';

    private const STATE = 'update_alert_state';

    private const DAY = 86400;

    /** GitHub limits checks per server address, which many sites on shared hosting have in common. */
    private const RETRY_AFTER = 7200;

    /** One a day, so a mail server that is down for a while does not cost the owner the message. */
    private const MAX_TRIES = 3;

    public static function enabled(): bool
    {
        return config('cms.update_alerts') && Cms::setting('notify_on_update', '1') !== '0';
    }

    /** Called after a page was sent and by the scheduler. Costs no query unless a check is due. */
    public static function runIfDue(): void
    {
        try {
            if (self::enabled() && self::due() && self::claim()) {
                self::check();
            }
        } catch (Throwable $e) {
            // The visitor already has the page; a problem here must stay out of their way.
            report($e);
        }
    }

    /** The newer version for the dashboard notice, from the last check (never asks GitHub itself). */
    public static function newerVersion(): ?string
    {
        $version = (string) Cms::setting(UpdateChecker::LATEST_SETTING, '');

        return self::enabled() && self::isNewer($version) ? $version : null;
    }

    private static function isNewer(string $version): bool
    {
        return version_compare($version, UpdateChecker::currentVersion(), '>');
    }

    private static function due(): bool
    {
        $next = (int) Cms::setting(self::NEXT_CHECK, 0);

        // Far ahead means the server's clock was wrong when it was saved. The spare day is for sites on
        // two servers whose clocks differ a little: both would check otherwise.
        return $next <= time() || $next > time() + 2 * self::DAY;
    }

    /** Two visitors can get here together. Each write is one statement, and only one of them changes the row. */
    private static function claim(): bool
    {
        $seen = Cms::setting(self::NEXT_CHECK);
        $next = ['value' => (string) (time() + self::DAY), 'group' => 'technical', 'updated_at' => now()];
        $table = DB::table('settings');

        $claimed = $seen === null
            ? $table->insertOrIgnore($next + ['key' => self::NEXT_CHECK, 'created_at' => now()])
            : $table->where('key', self::NEXT_CHECK)->where('value', $seen)->update($next);
        Cms::flushMemoryCache();

        return $claimed === 1;
    }

    private static function check(): void
    {
        $latest = UpdateChecker::latest();
        if (! isset($latest['version'])) {
            Cms::setSetting(self::NEXT_CHECK, (string) (time() + self::RETRY_AFTER), 'technical');

            return;
        }

        $version = $latest['version'];
        if (! self::isNewer($version) || ! NotificationService::alertsConfigured()) {
            return;
        }

        $state = json_decode((string) Cms::setting(self::STATE, ''), true);
        if (! is_array($state) || ($state['version'] ?? null) !== $version) {
            $state = ['version' => $version, 'tries' => 0, 'sent' => false];
        }
        if ($state['sent'] || $state['tries'] >= self::MAX_TRIES) {
            return;
        }

        // Counted before sending: if the host stops this request part-way, the tries still run out.
        $state['tries']++;
        Cms::setSetting(self::STATE, json_encode($state), 'technical');
        if (NotificationService::notifyNewVersion($version, $latest['notes_url'])) {
            $state['sent'] = true;
            Cms::setSetting(self::STATE, json_encode($state), 'technical');
        }
    }
}
