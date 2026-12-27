<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use Throwable;

final class Trash
{
    /** Admin address => what is in that Trash. */
    public const TYPES = ['pages' => Page::class, 'posts' => Post::class, 'products' => Product::class];

    private const NEXT_CLEAR = 'trash_next_clear';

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
