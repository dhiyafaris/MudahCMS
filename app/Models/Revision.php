<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Revision extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_POST = 'post';
    public const TYPE_PAGE = 'page';
    public const TYPE_BLOCK = 'block';
    public const TYPE_THEME_FILE = 'theme_file';
    public const TYPE_THEME_TOKENS = 'theme_tokens';

    public const TYPE_ADDON_FILE = 'addon_file';

    /** Revisions of theme / add-on code: only a Super Admin may see or restore them. */
    public const CODE_TYPES = [self::TYPE_THEME_FILE, self::TYPE_ADDON_FILE];

    protected $fillable = [
        'resource_type',
        'resource_key',
        'label',
        'payload',
        'user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Save a revision snapshot and automatically retain only the latest $maxVersions (default 20).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function record(
        string $type,
        string $key,
        string $label,
        array $payload,
        ?int $userId = null,
        int $maxVersions = 20
    ): self {
        $revision = static::create([
            'resource_type' => $type,
            'resource_key' => $key,
            'label' => $label,
            'payload' => $payload,
            'user_id' => $userId,
            'created_at' => now(),
        ]);

        // Prune older revisions beyond $maxVersions
        $keepIds = static::query()
            ->where('resource_type', $type)
            ->where('resource_key', $key)
            ->orderByDesc('id')
            ->limit($maxVersions)
            ->pluck('id');

        static::query()
            ->where('resource_type', $type)
            ->where('resource_key', $key)
            ->whereNotIn('id', $keepIds)
            ->delete();

        return $revision;
    }
}
