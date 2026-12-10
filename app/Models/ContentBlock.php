<?php

namespace App\Models;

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

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
