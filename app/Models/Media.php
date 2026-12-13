<?php

namespace App\Models;

use App\Support\Cms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        $path = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '' || ! str_starts_with($path, 'uploads/')) {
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
}
