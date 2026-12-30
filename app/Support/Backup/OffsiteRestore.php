<?php

namespace App\Support\Backup;

use App\Support\AddonManager;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\LongTask;
use App\Support\Security\SavedSecrets;
use App\Support\ThemeManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Opens a locked backup, also on another site: its saved secrets are moved to this site's own key. */
final class OffsiteRestore
{
    /** The file in the backup that says what it is. */
    public const DETAILS = 'backup.json';

    private const DATABASE = 'database/database.sqlite';

    private ZipArchive $zip;

    private function __construct(private readonly string $zipPath, public readonly string $database)
    {
        $this->zip = new ZipArchive;
    }

    /**
     * Nothing on the site changes yet. Call close() when done.
     *
     * @throws RuntimeException with a message for the owner
     */
    public static function open(string $locked, string $code): self
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException(__('cms.offsite.needs_zip'));
        }

        LongTask::allow(300);
        BackupManager::requireSpace((int) filesize($locked));
        $path = BackupManager::workFolder().'/open-'.Str::random(16);
        $backup = new self($path.'.zip', $path.'.sqlite');
        try {
            LockedFile::unlock($locked, $backup->zipPath, $code);
            $backup->unpackDatabase();

            return $backup;
        } catch (Throwable $e) {
            $backup->close();
            throw $e;
        }
    }

    private function unpackDatabase(): void
    {
        if ($this->zip->open($this->zipPath) !== true) {
            throw new RuntimeException(__('cms.offsite.damaged'));
        }
        $details = json_decode((string) $this->zip->getFromName(self::DETAILS), true);
        $size = $this->zip->statName(self::DATABASE)['size'] ?? null;
        if (! is_array($details) || $size === null || ! is_string($details['app_key'] ?? null) || ! is_string($details['version'] ?? null)) {
            throw new RuntimeException(__('cms.offsite.damaged'));
        }
        // An older CMS can't use a newer database.
        if (($details['format'] ?? 0) !== 1 || version_compare($details['version'], (string) config('cms.version'), '>')) {
            throw new RuntimeException(__('cms.offsite.newer', ['version' => $details['version']]));
        }

        BackupManager::requireSpace((int) $size);
        $from = $this->zip->getStream(self::DATABASE);
        $to = @fopen($this->database, 'wb');
        $copied = $from && $to ? stream_copy_to_stream($from, $to) : false;
        array_map('fclose', array_filter([$from, $to]));
        if ($copied !== $size) {
            throw new RuntimeException(__('cms.offsite.damaged'));
        }

        if ($details['app_key'] !== (string) config('app.key')) {
            $this->useThisSitesKey($details['app_key']);
        }
    }

    /** Two-step login and saved passwords in the backup were encrypted with the other site's key. */
    private function useThisSitesKey(string $oldKey): void
    {
        config(['database.connections.opened_backup' => ['driver' => 'sqlite', 'database' => $this->database, 'prefix' => '', 'foreign_key_constraints' => false]]);
        try {
            $db = DB::connection('opened_backup');
            $db->transaction(fn () => SavedSecrets::moveToKey($db, $oldKey, (string) config('app.key')));
        } catch (Throwable $e) {
            report($e);
            throw new RuntimeException(__('cms.offsite.damaged'), 0, $e);
        } finally {
            DB::purge('opened_backup');
        }
    }

    /**
     * Puts the owner's themes and add-ons back, through the same safety check as any upload. One that
     * replaces an installed version keeps that version ("Restore previous version").
     *
     * @return list<string> the ones that could not be put back
     */
    public function installExtensions(): array
    {
        $found = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = (string) $this->zip->getNameIndex($i);
            if (preg_match('#^(themes|addons)/('.ExtensionSlug::PATTERN.')/(.+)$#D', $name, $m) === 1) {
                $found[$m[1] === 'themes' ? 'theme' : 'addon'][$m[2]][$m[3]] = $i;
            }
        }

        $failed = [];
        foreach ($found as $kind => $extensions) {
            foreach ($extensions as $slug => $files) {
                $slug = (string) $slug;
                if ($kind === 'theme' ? ThemeManager::isBuiltIn($slug) : $this->isOlderBuiltInAddon($slug, $files)) {
                    continue;
                }
                try {
                    $this->installExtension($kind, $slug, $files);
                } catch (Throwable $e) {
                    report($e);
                    $failed[] = $slug;
                }
            }
        }

        return $failed;
    }

    /**
     * Add-ons that come with the CMS may have been fixed since the backup was made.
     *
     * @param  array<string, int>  $files
     */
    private function isOlderBuiltInAddon(string $slug, array $files): bool
    {
        if (! in_array($slug, AddonManager::BUILT_IN, true) || ! isset($files['addon.json'])) {
            return false;
        }
        $version = function (string|false $json): string {
            $version = (json_decode((string) $json, true) ?: [])['version'] ?? null;

            return is_string($version) ? $version : '0';
        };

        return version_compare(
            $version($this->zip->getFromIndex($files['addon.json'])),
            $version(@file_get_contents(ExtensionReplacer::livePath('addon', $slug).'/addon.json')),
            '<',
        );
    }

    /** @param array<string, int> $files name inside the theme or add-on => place in the backup */
    private function installExtension(string $kind, string $slug, array $files): void
    {
        $live = ExtensionReplacer::livePath($kind, $slug);
        $same = File::isDirectory($live) && count(File::allFiles($live, true)) === count($files);
        $upload = $this->zipPath.'.'.$kind;
        $zip = new ZipArchive;
        $zip->open($upload, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $index) {
            $content = $this->zip->getFromIndex($index);
            $zip->addFromString($name, (string) $content);
            $same = $same && @file_get_contents($live.'/'.$name) === $content;
        }
        $zip->close();

        try {
            if ($same) {
                return;
            }
            $checked = ExtensionSecurityScanner::stageAndValidateZip($upload, $kind);
            if (! $checked['valid']) {
                throw new RuntimeException("{$kind} {$slug} from the backup was refused: ".implode(' ', $checked['errors']));
            }
            ExtensionReplacer::exists($kind, $slug)
                ? ExtensionReplacer::replace($kind, $slug, $checked['staging_dir'])
                : ExtensionReplacer::install($kind, $slug, $checked['staging_dir']);
        } finally {
            File::delete($upload);
        }
    }

    public function close(): void
    {
        rescue(fn () => @$this->zip->close(), report: false);
        File::delete([$this->zipPath, $this->database]);
    }
}
