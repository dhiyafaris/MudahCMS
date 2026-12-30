<?php

namespace App\Models;

use App\Support\Cms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Media extends Model
{
    protected $table = 'media';

    protected $fillable = [
        'filename',
        'original_name',
        'path',
        'mime_type',
        'size',
        'alt_text',
        'width',
        'height',
        'uploaded_by',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => self::flushAltCache());
        static::deleted(fn () => self::flushAltCache());
    }

    /** @var array<string, string>|null path => alt text, loaded once per request */
    private static ?array $altByPath = null;

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return asset($this->path);
    }

    public function relativeUrl(): string
    {
        return Cms::resolvePublicUrl('/'.ltrim($this->path, '/'));
    }

    /**
     * The alt text written in the Media Library for an image URL on this site, or '' when the
     * image isn't in the library or has none. Alt text that is just the file name (what older
     * versions saved on upload) counts as none.
     */
    public static function altFor(string $url): string
    {
        $path = Cms::uploadPath($url);
        if ($path === null) {
            return '';
        }

        if (self::$altByPath === null) {
            self::$altByPath = [];
            try {
                self::query()->whereNotNull('alt_text')->where('alt_text', '!=', '')
                    ->get(['path', 'alt_text', 'original_name'])
                    ->each(function (self $m) {
                        if ($m->alt_text !== pathinfo((string) $m->original_name, PATHINFO_FILENAME)) {
                            self::$altByPath[ltrim($m->path, '/')] = (string) $m->alt_text;
                        }
                    });
            } catch (\Throwable) {
                // No media table yet (fresh install): no alt text to find.
            }
        }

        return self::$altByPath[$path] ?? '';
    }

    public static function flushAltCache(): void
    {
        self::$altByPath = null;
    }

    public function hasRealAltText(): bool
    {
        $alt = trim((string) $this->alt_text);

        return $alt !== '' && $alt !== pathinfo((string) $this->original_name, PATHINFO_FILENAME);
    }

    public function humanSize(): string
    {
        $bytes = $this->size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    /**
     * Where this file is still shown on the site, by name, e.g. ["Page: About Us", "Product: Mug"].
     * Looks for the file's path (with or without the site's folder in front).
     *
     * @return list<string>
     */
    public function usedIn(): array
    {
        $needle = '/'.ltrim((string) $this->path, '/');
        $like = self::likePattern($needle);
        $places = [];

        $checks = [
            ['pages', ['body', 'sections_json', 'featured_image'], 'title', 'cms.media.used_page'],
            ['posts', ['body', 'featured_image'], 'title', 'cms.media.used_post'],
            ['products', ['image_url', 'description'], 'name', 'cms.media.used_product'],
            ['gallery_items', ['image_url'], 'title', 'cms.media.used_gallery'],
            ['content_blocks', ['content'], 'label', 'cms.media.used_block'],
            ['settings', ['value'], 'key', 'cms.media.used_setting'],
        ];
        foreach ($checks as [$table, $columns, $labelColumn, $key]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
            if ($existing === []) {
                continue;
            }
            $rows = DB::table($table)
                ->where(function ($q) use ($existing, $like) {
                    foreach ($existing as $column) {
                        $q->orWhereRaw($column." LIKE ? ESCAPE '!'", [$like]);
                    }
                })
                ->limit(5)
                ->get(Schema::hasColumn($table, 'trashed_at') ? [$labelColumn, 'trashed_at'] : [$labelColumn]);
            foreach ($rows as $row) {
                $place = __($key, ['name' => (string) $row->{$labelColumn}]);
                $places[] = ($row->trashed_at ?? null) === null ? $place : __('cms.media.used_in_trash', ['place' => $place]);
            }
        }

        return $places;
    }

    /**
     * "%text%" for a LIKE … ESCAPE '!' query, with %, _ and ! matched literally. A declared escape
     * character works the same on SQLite (which has no default one) and MySQL.
     */
    public static function likePattern(string $text): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
    }
}
