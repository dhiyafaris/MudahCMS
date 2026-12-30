<?php

namespace App\Support\Backup;

use App\Support\Cms;
use App\Support\NotificationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The owner's own Dropbox. One app folder can hold several sites, so each has a folder of its own in it:
 * "Backups" for the locked copies and "Photos" (see OffsitePhotos).
 */
final class DropboxPlace implements OffsitePlace
{
    public const TOKEN = 'offsite_dropbox_token_enc';

    public const FOLDER = 'offsite_dropbox_folder';

    /** "1" when the site this one was copied from may still use the same connection. */
    public const SHARED = 'offsite_dropbox_shared';

    private const KEEP = 30;

    private ?DropboxClient $client = null;

    public function key(): string
    {
        return 'dropbox';
    }

    public function label(): string
    {
        return 'Dropbox';
    }

    public function connected(): bool
    {
        return DropboxClient::available() && self::token() !== '';
    }

    private static function token(): string
    {
        $saved = (string) Cms::setting(self::TOKEN, '');

        return $saved === '' ? '' : (string) rescue(fn () => Crypt::decryptString($saved), '', false);
    }

    /** Dropbox itself takes far more; this is about what a shared host can pack and send. */
    public function maxBytes(): int
    {
        return 1_000_000_000;
    }

    public function client(): DropboxClient
    {
        if (! $this->connected()) {
            throw new RuntimeException(__('cms.offsite.not_connected', ['place' => $this->label()]));
        }

        return $this->client ??= new DropboxClient(self::token());
    }

    /** Copies stop until the owner turns them on again with their password: this may be another account. */
    public static function connect(string $refreshToken): void
    {
        OffsiteBackup::all()['dropbox']->turn(false);
        Cms::setSetting(self::TOKEN, Crypt::encryptString($refreshToken), 'technical');
        Cms::setSetting(self::SHARED, '0', 'technical');
        Cms::flushMemoryCache();
        // Named before the first copy is packed, so every copy knows its folder.
        self::folder();
    }

    public function disconnect(): void
    {
        OffsiteBackup::all()['dropbox']->turn(false);
        // Ending a shared connection would stop the other site's copies too. If Dropbox can't be reached,
        // the owner can still remove the app in their Dropbox settings.
        if (Cms::setting(self::SHARED, '0') !== '1') {
            rescue(fn () => $this->client()->revoke(), report: false);
        }
        Cms::setSetting(self::TOKEN, '', 'technical');
        Cms::flushMemoryCache();
    }

    /** For a copy of a site at another address, so it can't touch what the first one sent. */
    public static function startNewFolder(): void
    {
        Cms::setSetting(self::SHARED, '1', 'technical');
        Cms::setSetting(self::FOLDER, '', 'technical');
        self::folder();
    }

    /** This site's folder. The name stays the same when the site is renamed or moved to other hosting. */
    public static function folder(): string
    {
        $folder = (string) Cms::setting(self::FOLDER, '');
        if (preg_match('/^[a-z0-9-]{1,80}$/D', $folder) !== 1) {
            $folder = (Str::slug(Str::limit(NotificationService::siteName(), 60, '')) ?: 'website').'-'.strtolower(Str::random(6));
            Cms::setSetting(self::FOLDER, $folder, 'technical');
        }

        return $folder;
    }

    public function send(string $path, string $name, string $caption, bool $loud): void
    {
        $this->client()->upload($path, '/'.self::folder().'/Backups/'.$name);
        // The copy arrived: old ones that can't be deleted now go next time.
        rescue(fn () => $this->deleteOldCopies(), report: false);
    }

    private function deleteOldCopies(): void
    {
        foreach (array_slice($this->copies(self::folder()), self::KEEP) as $copy) {
            $this->client()->delete($copy['path']);
        }
    }

    // ---- Getting things back ----

    /** @return list<string> the folder of every site that uses this Dropbox */
    public function sites(): array
    {
        return array_column(array_filter($this->client()->list(''), fn ($entry) => $entry['tag'] === 'folder'), 'name');
    }

    /** @return list<array{tag: string, name: string, path: string, size: int, time: int}> newest first */
    public function copies(string $site): array
    {
        $copies = array_filter($this->client()->list('/'.$site.'/Backups'), fn ($entry) => $entry['tag'] === 'file' && BackupManager::isLockedName($entry['name']));
        usort($copies, fn ($a, $b) => $b['time'] <=> $a['time']);

        return $copies;
    }

    /** Puts a copy in the backup folder, where Restore a Backup lists it. */
    public function fetch(string $site, string $name): void
    {
        $copy = collect($this->copies($site))->firstWhere('name', $name) ?? throw new RuntimeException(__('cms.offsite.copy_gone'));
        $part = BackupManager::directory().'/'.Str::random(16).BackupManager::PART;
        $this->client()->download($copy['path'], $part, $copy['size']);
        if (! LockedFile::isLocked($part) || ! @rename($part, BackupManager::directory().'/'.$name)) {
            @unlink($part);
            throw new RuntimeException(__('cms.offsite.damaged'));
        }
    }
}
