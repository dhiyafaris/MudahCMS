<?php

namespace App\Support\Update;

use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\TimedJob;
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
            if (self::enabled() && TimedJob::claim(self::NEXT_CHECK, self::DAY)) {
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

    private static function check(): void
    {
        $latest = UpdateChecker::latest();
        if (! isset($latest['version'])) {
            TimedJob::runAgainIn(self::NEXT_CHECK, self::RETRY_AFTER);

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
