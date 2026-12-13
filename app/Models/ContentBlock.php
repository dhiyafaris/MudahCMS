<?php

namespace App\Models;

use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentBlock extends Model
{
    public const TYPE_TEXT = 'text';
    public const TYPE_RICHTEXT = 'richtext';
    public const TYPE_IMAGE = 'image';

    protected $fillable = [
        'key',
        'page_group',
        'type',
        'label',
        'content',
        'updated_by',
    ];

    /** The one cleaning rule for block content, used by every path that saves or restores a block. */
    public static function sanitizeContent(string $type, string $raw): string
    {
        return match ($type) {
            self::TYPE_RICHTEXT => HtmlSanitizer::sanitize($raw),
            self::TYPE_IMAGE => HtmlSanitizer::sanitizeImageUrl($raw),
            default => HtmlSanitizer::sanitizePlainText($raw),
        };
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
