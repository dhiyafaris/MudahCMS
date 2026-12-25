<?php

namespace App\Support\Backup;

use App\Models\SecurityLog;
use App\Support\Cms;
use App\Support\LongTask;
use App\Support\NotificationService;
use App\Support\TimedJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A locked copy of the site's data sent outside the hosting once a day. Everything in it can only be
 * opened with the recovery code, which the owner saved: the place it goes to may be shared with others.
 */
final class OffsiteBackup
{
    private const CODE = 'offsite_code_enc';

    private const DAY = 82800; // 23 hours, so the time of day does not slowly move forward

    private const RETRY = 7200;

    /** After this many failures in a row, once a day is enough. */
    private const QUICK_RETRIES = 3;

    /** A copy still "being sent" after this long was stopped by the host. */
    private const STUCK = 900;

    public function __construct(public readonly OffsitePlace $place) {}

    /** @return array<string, self> */
    public static function all(): array
    {
        return ['telegram' => new self(new TelegramPlace)] + (DropboxClient::available() ? ['dropbox' => new self(new DropboxPlace)] : []);
    }

    /** Called after a page was sent and by the scheduler. Never disturbs the visitor. */
    public static function runDue(): void
    {
        foreach (self::all() as $backup) {
            rescue(fn () => $backup->runIfDue());
            if ($backup->place instanceof DropboxPlace && $backup->isOn() && $backup->place->connected()) {
                rescue(fn () => (new OffsitePhotos($backup->place))->runIfDue());
            }
        }
    }

    // ---- The recovery code, one for all places ----

    /** The saved code, or null when there is none (or it can't be read any more). */
    public static function code(): ?string
    {
        $saved = (string) Cms::setting(self::CODE, '');

        return $saved === '' ? null : rescue(fn () => Crypt::decryptString($saved), null, false);
    }

    /** Older copies still need the code they were made with. */
    public static function makeCode(): string
    {
        $code = LockedFile::newCode();
        Cms::setSetting(self::CODE, Crypt::encryptString($code), 'technical');

        return $code;
    }

    // ---- One place ----

    public function isOn(): bool
    {
        return Cms::setting('offsite_'.$this->place->key(), '0') === '1';
    }

    public function turn(bool $on): void
    {
        Cms::setSetting('offsite_'.$this->place->key(), $on ? '1' : '0', 'technical');
        Cms::setSetting($this->addressSetting(), $on ? self::address() : '', 'technical');
        $this->save(['started' => 0, 'error' => '', 'failures' => 0, 'moved' => false]);
        if ($this->place instanceof DropboxPlace) {
            OffsitePhotos::startOver();
        }
    }

    private function addressSetting(): string
    {
        return 'offsite_'.$this->place->key().'_address';
    }

    /** Where this site is opened now, such as "example.com" or "example.com/shop". */
    private static function address(): string
    {
        return (string) preg_replace('/^www\./', '', strtolower(request()->getHttpHost().request()->getBasePath()));
    }

    /**
     * Runs $restore. A backup is a picture of the site while it was being sent, so the restored site would
     * think that send never ended. The Dropbox connected now stays: the one in the backup may be gone.
     *
     * A site restored at another address, such as a test site, stops sending until the owner turns it on
     * there. Otherwise its copies would push the real site's out of the last ones kept.
     */
    public static function whileRestoring(callable $restore): mixed
    {
        $dropbox = (string) Cms::setting(DropboxPlace::TOKEN, '');
        $result = $restore();
        if ($dropbox !== '') {
            Cms::setSetting(DropboxPlace::TOKEN, $dropbox, 'technical');
        }
        foreach (self::all() as $backup) {
            if ($backup->isOn() && Cms::setting($backup->addressSetting(), '') !== self::address()) {
                $backup->turn(false);
                $backup->save(['moved' => true]);
                if ($backup->place instanceof DropboxPlace) {
                    DropboxPlace::startNewFolder();
                }
            } elseif ($backup->state()['started'] > 0) {
                $backup->save(['started' => 0]);
            }
        }

        return $result;
    }

    /** @return array{sent: int, started: int, error: string, failed: int, failures: int, reminded: string, moved: bool} */
    public function state(): array
    {
        return self::readState('offsite_'.$this->place->key().'_state', ['sent' => 0, 'started' => 0, 'error' => '', 'failed' => 0, 'failures' => 0, 'reminded' => '', 'moved' => false]);
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param  T  $state  every value there can be, with its default
     * @return T
     */
    public static function readState(string $setting, array $state): array
    {
        $saved = json_decode((string) Cms::setting($setting, ''), true);
        foreach ($state as $key => $default) {
            // A saved value of another type was not written by us.
            if (is_array($saved) && get_debug_type($saved[$key] ?? null) === get_debug_type($default)) {
                $state[$key] = $saved[$key];
            }
        }

        return $state;
    }

    /** What the owner should fix, or null when all is well. */
    public function problem(): ?string
    {
        $state = $this->state();
        if (! $this->isOn()) {
            return $state['moved'] ? __('cms.offsite.moved', ['place' => $this->place->label()]) : null;
        }

        return match (true) {
            ! $this->place->connected() => __('cms.offsite.not_connected', ['place' => $this->place->label()]),
            self::code() === null => __('cms.offsite.no_code'),
            $state['error'] !== '' => $state['error'],
            $state['started'] > 0 && $state['started'] < now()->getTimestamp() - self::STUCK => __('cms.offsite.stopped'),
            $this->place instanceof DropboxPlace && OffsitePhotos::state()['error'] !== '' => __('cms.offsite.photos_problem').' '.OffsitePhotos::state()['error'],
            default => null,
        };
    }

    private function runIfDue(): void
    {
        if (! $this->isOn() || ! $this->place->connected() || ! BackupManager::available()
            || ! TimedJob::claim($this->nextSetting(), self::DAY)) {
            return;
        }

        rescue(fn () => $this->sendNow(), report: false);
    }

    /** @throws RuntimeException with a message for the owner */
    public function sendNow(): void
    {
        $lock = Cache::lock('offsite-'.$this->place->key(), 900);
        if (! $lock->get()) {
            throw new RuntimeException(__('cms.offsite.busy'));
        }

        LongTask::allowToFinish(600);
        // Set before the work: if the host stops this part-way, it is not tried on every visit.
        TimedJob::runAgainIn($this->nextSetting(), self::DAY);
        $this->save(['started' => now()->getTimestamp()]);

        try {
            $month = Cms::localNow()->format('Y-m');
            $state = $this->state();
            $remind = $state['reminded'] !== '' && $state['reminded'] !== $month;
            $this->sendLockedCopy($remind);
            $this->save(['sent' => now()->getTimestamp(), 'started' => 0, 'error' => '', 'failures' => 0, 'reminded' => $month]);
        } catch (Throwable $e) {
            // Only our own errors are written for owners; others may hold paths or secrets.
            $message = $e instanceof RuntimeException && get_class($e) === RuntimeException::class ? $e->getMessage() : __('cms.system.backup_failed');
            if ($message !== $e->getMessage()) {
                report($e);
            }
            $failures = $this->state()['failures'] + 1;
            $this->save(['started' => 0, 'error' => $message, 'failed' => now()->getTimestamp(), 'failures' => $failures]);
            if ($failures <= self::QUICK_RETRIES) {
                TimedJob::runAgainIn($this->nextSetting(), self::RETRY);
            }
            throw new RuntimeException($message, 0, $e);
        } finally {
            $lock->release();
        }
        SecurityLog::record('backup_offsite', 'info', null, null, 'Locked backup sent to '.$this->place->label().'.');
    }

    private function sendLockedCopy(bool $remind): void
    {
        $code = self::code() ?? throw new RuntimeException(__('cms.offsite.no_code'));
        $locked = BackupManager::workFolder().'/offsite-'.Str::random(16).'.'.LockedFile::EXTENSION;
        $zip = FullBackup::essentials();
        try {
            BackupManager::requireSpace((int) filesize($zip));
            LockedFile::lock($zip, $locked, $code);
            // Only the locked copy is needed from here on.
            File::delete($zip);

            $size = (int) filesize($locked);
            if ($size > $this->place->maxBytes()) {
                throw new RuntimeException(__('cms.offsite.too_big', [
                    'size' => ceil($size / 1_000_000), 'place' => $this->place->label(), 'max' => round($this->place->maxBytes() / 1_000_000),
                ]));
            }

            $site = NotificationService::siteName();
            $name = (Str::slug(Str::limit($site, 60, '')) ?: 'website').'-'.Cms::localNow()->format('Y-m-d-Hi').'.'.LockedFile::EXTENSION;
            $caption = __('cms.offsite.caption', ['site' => $site]);
            $this->place->send($locked, $name, $remind ? $caption."\n\n".__('cms.offsite.reminder') : $caption, $remind);
        } finally {
            File::delete([$zip, $locked]);
        }
    }

    private function nextSetting(): string
    {
        return 'offsite_'.$this->place->key().'_next';
    }

    private function save(array $changes): void
    {
        Cms::setSetting('offsite_'.$this->place->key().'_state', json_encode($changes + $this->state()), 'technical');
    }
}
