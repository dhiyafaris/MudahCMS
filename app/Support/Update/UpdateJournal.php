<?php

namespace App\Support\Update;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The update's undo lists, for a database update that adds or moves files while an update is
 * finishing (see OwnThemeRescue).
 *
 * Kept apart from Updater on purpose: a one-click update runs its database updates inside the
 * request that is already running the OLD version's Updater, so a database update can't rely on
 * anything new in Updater. This class is new, so PHP loads it from the new files. It only reads
 * and writes the files every version's updater already uses (state.json, rollback/files,
 * rollback/created.json and rollback/moved.json), so the old version's "failed update" and the new
 * version's "Undo last update" both put the site back as it was.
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
        $state = json_decode((string) @file_get_contents($this->work.'/state.json'), true);

        return is_array($state) && ($state['status'] ?? '') === 'swapped';
    }

    /** Where the undo copy keeps the old version of a file, given its path inside the site. */
    public function oldCopyOf(string $absolutePath): string
    {
        return $this->work.'/rollback/files/'.$this->relative($absolutePath);
    }

    /** Files a database update added: Undo or a failed update deletes them like the update's own new files. */
    public function addedDuringFinish(array $absolutePaths): void
    {
        $list = $this->work.'/rollback/created.json';
        $created = json_decode((string) @file_get_contents($list), true) ?: [];
        foreach ($absolutePaths as $path) {
            $created[] = $this->relative($path);
        }
        File::put($list, json_encode(array_values(array_unique($created))));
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
        $list = $this->work.'/rollback/moved.json';
        $moved = json_decode((string) @file_get_contents($list), true) ?: [];
        $moved[] = $rel;
        File::put($list, json_encode($moved));
        if (! @rename($absolutePath, $aside)) {
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => $rel]));
        }
    }

    private function relative(string $absolutePath): string
    {
        $path = str_replace('\\', '/', $absolutePath);
        if (! str_starts_with($path, $this->root.'/') || str_contains($path, '/../')) {
            throw new RuntimeException(__('cms.update.swap_failed', ['file' => $path]));
        }

        return substr($path, strlen($this->root) + 1);
    }
}
