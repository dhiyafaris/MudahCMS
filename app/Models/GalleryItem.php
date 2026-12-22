<?php

namespace App\Models;

use App\Support\Cms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GalleryItem extends Model
{
    protected $fillable = [
        'title',
        'category',
        'image_url',
        'caption',
        'sort_order',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->orderBy('sort_order')->orderByDesc('id');
    }

    public function resolvedImageUrl(): string
    {
        // A deleted file gives '', and the gallery leaves the item out
        if (Cms::uploadIsMissing((string) $this->image_url)) {
            return '';
        }

        return Cms::resolvePublicUrl((string) $this->image_url);
    }
}
