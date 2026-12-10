<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BioLink extends Model
{
    public const STYLE_DEFAULT = 'default';
    public const STYLE_HIGHLIGHT = 'highlight';
    public const STYLE_OUTLINE = 'outline';

    protected $fillable = [
        'title',
        'url',
        'subtitle',
        'icon',
        'button_style',
        'sort_order',
        'is_active',
        'click_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'click_count' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
