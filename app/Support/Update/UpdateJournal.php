<?php

namespace App\Support\Update;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The update's undo lists: what an update, or a database update that runs while it finishes (see
 * OwnThemeRescue), added to the site or moved aside.
 *
 * Kept apart from Updater so that a database update never depends on which version's Updater is
 * loaded. rollback/journal.txt is only ever added to, one line per file, and rollback/files holds
 * the old files themselves, so Undo works from those two. created.json and moved.json say the same
 * in the layout v1.1.6 reads.
 */
final class UpdateJournal
{
    private string $root;

    private string $work;

    public function __construct(?string $root = null, ?string $work = null)
    {
        $this->root = rtrim(str_replace('\\', '/', $root ?? base_path()), '/');
        $this->work = rtrim(str_replace('\\', '/', $work ?? storage_path('app/private/update')), '/');
    }

    /** True while an update has swapped its files in and is running its database updates. */
    public function finishing(): bool
    {
        return (self::readJson($this->work.'/state.json')['status'] ?? '') === 'swapped';
    }

    /** Where the undo copy keeps the old version of a file, given its path inside the site. */
    public function oldCopyOf(string $absolutePath): string
    {
        return $this->work.'/rollback/files/'.$this->relative($absolutePath);
    }

    /** Files a database update added: Undo or a failed update deletes them like the update's own new files. */
    public function addedDuringFinish(array $absolutePaths): void
    {
        $added = array_map($this->relative(...), $absolutePaths);
        self::append($this->work.'/rollback/journal.txt', implode('', array_map(fn ($rel) => 'C '.$rel."\n", $added)));
        $list = $this->work.'/rollback/created.json';
        self::writeJson($list, array_values(array_unique([...self::readJson($list), ...$added])));
    }

    /** Takes a file away from the site into the undo copy, so Undo or a failed update puts it back. */
    public function moveAsideDuringFinish(string $absolutePath): void
    {
        $rel = $this->relative($absolutePath);
        $aside = $this->work.'/rollback/files/'.$rel;
        if (File::exists($aside)) {
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => $rel]));
        }
        File::ensureDirectoryExists(dirname($aside), 0755);
        // Listed first: if the move is cut short, putting back a file that never left is harmless.
        self::append($this->work.'/rollback/journal.txt', 'M '.$rel."\n");
        $list = $this->work.'/rollback/moved.json';
        self::writeJson($list, [...self::readJson($list), $rel]);
        if (! @rename($absolutePath, $aside)) {
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => $rel]));
        }
    }

    /**
     * The owner's themes this update gave a new name, by their old name.
     *
     * @return array<string, array{slug: string, backup: bool, done: bool}>
     */
    public function rescues(): array
    {
        return self::readJson($this->work.'/rollback/rescued.json');
    }

    /** Written before the copy is made (done: false) and again after everything points at it. */
    public function recordRescue(string $oldSlug, string $newSlug, bool $backup, bool $done): void
    {
        self::writeJson($this->work.'/rollback/rescued.json', [$oldSlug => ['slug' => $newSlug, 'backup' => $backup, 'done' => $done]] + $this->rescues());
    }

    /** The whole file or nothing: a full disk or a killed request never leaves half a file behind. */
    public static function writeJson(string $path, array $data): void
    {
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $temp = $path.'.tmp';
        if (@file_put_contents($temp, $json) !== strlen($json) || ! @rename($temp, $path)) {
            @unlink($temp);
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => basename($path)]));
        }
    }

    /** Empty when the file is missing or damaged. */
    public static function readJson(string $path): array
    {
        $data = json_decode((string) @file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    public static function append(string $path, string $lines): void
    {
        if (@file_put_contents($path, $lines, FILE_APPEND) !== strlen($lines)) {
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => basename($path)]));
        }
    }

    private function relative(string $absolutePath): string
    {
        $path = str_replace('\\', '/', $absolutePath);
        if (! str_starts_with($path, $this->root.'/') || str_contains($path, '/../') || preg_match('/[\r\n]/', $path)) {
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => $path]));
        }

        return substr($path, strlen($this->root) + 1);
    }
}
