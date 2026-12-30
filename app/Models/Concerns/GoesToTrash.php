<?php

namespace App\Models\Concerns;

use App\Models\Revision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pages, articles and products wait in the Trash for a while before they are gone. Every ordinary
 * query leaves them out; inTrash() and withTrash() are the ways to reach them.
 *
 * In the Trash the address gets "~id" at the end, so something new can use the old one. "~" is never
 * part of a normal address.
 */
trait GoesToTrash
{
    public const TRASH_DAYS = 30;

    protected static function bootGoesToTrash(): void
    {
        static::addGlobalScope('trash', function (Builder $query): void {
            if (self::trashReady()) {
                $query->whereNull($query->qualifyColumn('trashed_at'));
            }
        });
    }

    protected function initializeGoesToTrash(): void
    {
        $this->mergeCasts(['trashed_at' => 'datetime']);
    }

    /** @return array<string, mixed> what hides the item, so it is still hidden when it is put back */
    abstract protected function hiddenValues(): array;

    /** Kept items, such as the home page, are left alone. */
    protected function onlyTrashable(Builder $query): Builder
    {
        return $query;
    }

    /** False between uploading a new version by hand and clicking "Run Database Updates". */
    public static function trashReady(): bool
    {
        $table = (new static)->getTable();

        return once(fn (): bool => Schema::hasColumn($table, 'trashed_at'));
    }

    /** Saving reaches items in the Trash too, so the person can be told instead of losing what they typed. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $saving = request()->routeIs('admin.*.update', 'admin.builder.save');

        return parent::resolveRouteBindingQuery($saving ? static::withTrash() : $query, $value, $field);
    }

    public static function withTrash(): Builder
    {
        return static::query()->withoutGlobalScope('trash');
    }

    public static function inTrash(): Builder
    {
        return static::withTrash()->whereNotNull('trashed_at');
    }

    /** One statement, so two clicks at once can't do it twice. False when there was nothing to move. */
    public function moveToTrash(): bool
    {
        return $this->onlyTrashable(static::query())->whereKey($this->getKey())->update([
            ...$this->hiddenValues(),
            // The address it has now, not the one it had when this request read it.
            'slug' => DB::raw("slug || '~' || id"),
            'trashed_at' => now(),
        ]) === 1;
    }

    public function addressBeforeTrash(): string
    {
        return Str::beforeLast((string) $this->slug, '~');
    }

    /** Back in its list, still hidden. Gets another address if its own is in use by now. */
    public static function putBack(int $id): ?static
    {
        return DB::transaction(function () use ($id): ?static {
            $item = static::inTrash()->lockForUpdate()->find($id);
            if (! $item) {
                return null;
            }
            // Again: a save at the moment it was moved to the Trash may have undone this.
            $item->forceFill($item->hiddenValues());
            $item->slug = static::generateUniqueSlug($item->addressBeforeTrash());
            $item->trashed_at = null;
            $item->save();

            return $item;
        }, 3);
    }

    public function trashDaysLeft(): int
    {
        return max(1, (int) ceil(now()->diffInSeconds($this->trashed_at->copy()->addDays(self::TRASH_DAYS)) / 86400));
    }

    /** Removes these for good, with their saved versions. Anything put back in the meantime stays. */
    public static function deleteForever(Builder $inTrash): int
    {
        return DB::transaction(function () use ($inTrash): int {
            $ids = $inTrash->limit(500)->pluck('id')->all();
            if (defined(static::class.'::REVISION_TYPE')) {
                Revision::query()->where('resource_type', static::REVISION_TYPE)
                    ->whereIn('resource_key', array_map(strval(...), $ids))->delete();
            }

            return static::inTrash()->whereKey($ids)->delete();
        }, 3);
    }
}
