<?php

namespace App\Support\Backup;

use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\ImageVariants;
use App\Support\LongTask;
use App\Support\TimedJob;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Uploaded photos in the owner's Dropbox. They are sent as ordinary images (the website shows them to
 * everyone anyway), only new ones each day, and a bit at a time so no request runs for long. Photos deleted
 * on the site stay in Dropbox: a hacked site must not be able to empty it this way.
 */
final class OffsitePhotos
{
    private const NEXT = 'offsite_photos_next';

    private const STATE = 'offsite_photos_state';

    private const DAY = 82800;

    private const MORE_LEFT = 300;

    private const RETRY = 7200;

    public function __construct(private readonly DropboxPlace $place) {}

    /** @return array{at: int, total: int, left: int, error: string, last: string} last: the photo tried last */
    public static function state(): array
    {
        return OffsiteBackup::readState(self::STATE, ['at' => 0, 'total' => 0, 'left' => 0, 'error' => '', 'last' => '']);
    }

    /** After turning copies on or off: no old errors, and the first photos go with the next visit. */
    public static function startOver(): void
    {
        Cms::setSetting(self::STATE, '', 'technical');
        TimedJob::runAgainIn(self::NEXT, 0);
    }

    public function runIfDue(): void
    {
        if (TimedJob::claim(self::NEXT, self::DAY)) {
            $this->send(LongTask::canRunAfterPage() ? 45 : 10);
        }
    }

    /** Sends new and changed photos until the time is up. The next visits do the rest. */
    private function send(int $seconds): void
    {
        $lock = Cache::lock('offsite-photos', 600);
        if (! $lock->get()) {
            return;
        }
        LongTask::allowToFinish(300);
        $state = self::state();
        try {
            $sent = $this->inDropbox(DropboxPlace::folder());
            $local = self::onThisSite();
            $waiting = array_filter($local, function (string $path, string $name) use ($sent): bool {
                $copy = $sent[mb_strtolower($name)] ?? null;

                return $copy === null || $copy['size'] !== (int) @filesize($path) || $copy['time'] < (int) @filemtime($path);
            }, ARRAY_FILTER_USE_BOTH);
            $odd = self::cannotBeSent(array_keys($local));
            $waiting = array_diff_key($waiting, array_flip($odd));
            // Go on after the photo tried last, so ones Dropbox won't take are not the first every time.
            ksort($waiting, SORT_STRING);
            $next = array_filter($waiting, fn (string $name): bool => strcmp($name, $state['last']) > 0, ARRAY_FILTER_USE_KEY);
            $waiting = $next + $waiting;
            $state = [
                'at' => now()->getTimestamp(),
                'total' => count($local),
                'left' => count($waiting) + count($odd),
                'error' => $odd === [] ? '' : __('cms.offsite.photos_names', ['names' => mb_scrub(implode(', ', array_slice($odd, 0, 5)))]),
            ] + $state;

            $until = microtime(true) + $seconds;
            $failedInARow = 0;
            $failed = count($odd);
            foreach ($waiting as $name => $path) {
                if (microtime(true) > $until || $failedInARow === 3) {
                    break;
                }
                $state['last'] = (string) $name;
                try {
                    // Deleted on the site a moment ago: nothing to send.
                    if (File::isFile($path)) {
                        $this->place->client()->upload($path, '/'.DropboxPlace::folder().'/Photos/'.$name);
                    }
                    $state['left']--;
                    $failedInARow = 0;
                } catch (RuntimeException $e) {
                    // One photo Dropbox won't take must not hold up the others.
                    $state['error'] = $e->getMessage();
                    $failed++;
                    $failedInARow += $e->getCode() === DropboxClient::REFUSED ? 0 : 1;
                }
            }
            TimedJob::runAgainIn(self::NEXT, match (true) {
                $failedInARow < 3 && $state['left'] > $failed => self::MORE_LEFT,
                $state['left'] > count($odd) => self::RETRY,
                default => self::DAY,
            });
        } catch (RuntimeException $e) {
            $state['error'] = $e->getMessage();
            TimedJob::runAgainIn(self::NEXT, self::RETRY);
        } finally {
            Cms::setSetting(self::STATE, (string) json_encode($state), 'technical');
            $lock->release();
        }
    }

    /**
     * Dropbox needs names it can read, and to it Photo.jpg and photo.jpg are the same file: one would
     * replace the other. Only photos put here by FTP or a ZIP can have such names.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function cannotBeSent(array $names): array
    {
        sort($names, SORT_STRING);
        $odd = $taken = [];
        foreach ($names as $name) {
            $small = mb_strtolower($name);
            if (! mb_check_encoding($name, 'UTF-8') || isset($taken[$small])) {
                $odd[] = $name;
            }
            $taken[$small] = true;
        }

        return $odd;
    }

    /**
     * Downloads photos this site doesn't have, for about $seconds. Never replaces a file.
     *
     * @return array{left: int, total: int}
     */
    public function fetch(string $site, int $seconds): array
    {
        LongTask::allow(300);
        $photos = $this->inDropbox($site);
        $missing = array_filter($photos, fn ($photo) => ! File::exists(public_path('uploads/'.$photo['relative'])));
        $left = count($missing);
        $until = microtime(true) + $seconds;
        $failedInARow = 0;
        foreach ($missing as $photo) {
            try {
                $left -= $this->fetchOne($photo) ? 1 : 0;
                $failedInARow = 0;
            } catch (RuntimeException $e) {
                // One that Dropbox won't give must not hold up the others.
                $failedInARow += $e->getCode() === DropboxClient::REFUSED ? 0 : 1;
                if ($failedInARow === 3) {
                    throw $e;
                }
            }
            if (microtime(true) > $until) {
                break;
            }
        }

        return ['left' => $left, 'total' => count($photos)];
    }

    /** @param array{relative: string, path: string, size: int, time: int} $photo */
    private function fetchOne(array $photo): bool
    {
        $part = BackupManager::workFolder().'/photo-'.Str::random(16);
        $this->place->client()->download($photo['path'], $part, $photo['size']);
        $target = public_path('uploads/'.$photo['relative']);
        // Anyone with access to that Dropbox could have put something else there.
        $isImage = @getimagesize($part) !== false;
        if ($isImage && ! File::exists($target)) {
            File::ensureDirectoryExists(dirname($target), 0755);
            if (! @rename($part, $target)) {
                File::delete($part);
                throw new RuntimeException(__('cms.offsite.photos_folder'));
            }
            @chmod($target, 0644);
            // So it isn't sent again as a changed photo.
            @touch($target, $photo['time']);
        }
        File::delete($part);

        return $isImage;
    }

    /** @return array<string, array{relative: string, path: string, size: int, time: int}> by name in small letters, as Dropbox ignores case */
    private function inDropbox(string $site): array
    {
        $root = '/'.$site.'/Photos';
        $photos = [];
        foreach ($this->place->client()->list($root, everythingBelow: true) as $entry) {
            $relative = substr($entry['path'], strlen($root) + 1);
            if ($entry['tag'] === 'file' && stripos($entry['path'], $root.'/') === 0 && self::isPhoto($relative)) {
                $photos[mb_strtolower($relative)] = ['relative' => $relative] + $entry;
            }
        }

        return $photos;
    }

    /** @return array<string, string> name inside the uploads folder => path */
    private static function onThisSite(): array
    {
        $root = public_path('uploads');
        if (! File::isDirectory($root)) {
            return [];
        }
        $photos = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
            if ($file->isFile() && ! $file->isLink() && self::isPhoto($name)) {
                $photos[$name] = $file->getPathname();
            }
        }

        return $photos;
    }

    /** An image with a safe path. The smaller copies for phones are left out: System & Backup makes them again. */
    private static function isPhoto(string $name): bool
    {
        return preg_match('#^[^\\\\:\x00-\x1f]+\.(jpe?g|png|gif|webp)$#iD', $name) === 1
            && ! preg_match('#(^|/)(\.|$|/)#', $name)
            && ! ExtensionSecurityScanner::isScriptName($name)
            && ! preg_match('/-('.implode('|', ImageVariants::WIDTHS).')w\.webp$/i', $name);
    }
}
