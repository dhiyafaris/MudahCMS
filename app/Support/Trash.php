<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use PDO;
use Throwable;

final class Trash
{
    /** Admin address => what is in that Trash. */
    public const TYPES = ['pages' => Page::class, 'posts' => Post::class, 'products' => Product::class];

    private const NEXT_CLEAR = 'trash_next_clear';

    /**
     * Someone moved this to the Trash while it was open in an editor. The form comes back with what was
     * typed, so it can be saved after putting the item back.
     */
    public static function refuseSave(Request $request, Model $item): never
    {
        abort_unless($item::inTrash()->whereKey($item->getKey())->exists(), 404);
        $message = __('cms.trash.cannot_save');
        if ($request->expectsJson()) {
            throw new HttpResponseException(response()->json(['ok' => false, 'message' => $message], 409));
        }

        $request->session()->now('_old_input', $request->except('_token', '_method'));
        $form = $request->route()->getController()->edit($item)->withErrors(['trash' => $message]);
        throw new HttpResponseException(response($form, 409));
    }

    /**
     * A backup is put back: what is in its Trash gets the full time again, or items from an old backup
     * would be deleted for good right away. Runs on the file, before the site uses it.
     */
    public static function startOver(string $databaseFile): void
    {
        $db = new PDO('sqlite:'.$databaseFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (self::TYPES as $model) {
            $table = (new $model)->getTable();
            // Backups from before the Trash don't have the column.
            if (in_array('trashed_at', $db->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_COLUMN, 1), true)) {
                $db->prepare("UPDATE {$table} SET trashed_at = ? WHERE trashed_at IS NOT NULL")->execute([now()->toDateTimeString()]);
            }
        }
    }

    /** Once a day, from an ordinary page view: removes what has been in the Trash for 30 days. */
    public static function clearOldIfDue(): void
    {
        try {
            if (! Page::trashReady() || ! TimedJob::claim(self::NEXT_CLEAR, 86400)) {
                return;
            }
            foreach (self::TYPES as $model) {
                $model::deleteForever($model::inTrash()->where('trashed_at', '<=', now()->subDays($model::TRASH_DAYS)));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
