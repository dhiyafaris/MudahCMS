<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Page extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'title',
        'slug',
        'body',
        'sections_json',
        'featured_image',
        'status',
        'show_in_nav',
        'is_home',
        'hide_header',
        'hide_footer',
        'nav_order',
        'meta_title',
        'meta_description',
        'author_id',
    ];

    protected function casts(): array
    {
        return [
            'show_in_nav' => 'boolean',
            'is_home' => 'boolean',
            'hide_header' => 'boolean',
            'hide_footer' => 'boolean',
            'nav_order' => 'integer',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeInNav(Builder $query): Builder
    {
        $query->published()->where('show_in_nav', true);

        if (Schema::hasColumn('pages', 'is_home')) {
            $query->where('is_home', false);
        }

        return $query
            ->orderBy('nav_order')
            ->orderBy('title');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        if (! is_string($this->sections_json) || trim($this->sections_json) === '') {
            return [];
        }

        $decoded = json_decode($this->sections_json, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    public function hasSections(): bool
    {
        return count($this->sections()) > 0;
    }

    public function publicUrl(): string
    {
        if ($this->is_home) {
            return route('home');
        }

        return route('pages.show', $this->slug);
    }

    public function featuredImageUrl(): ?string
    {
        if (! $this->featured_image) {
            return null;
        }

        return \App\Support\Cms::resolvePublicUrl($this->featured_image);
    }

    public static function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'page';
        $reserved = config('cms.reserved_slugs', []);
        $slug = in_array($base, $reserved, true) ? $base.'-page' : $base;
        $counter = 2;

        while (
            in_array($slug, $reserved, true) ||
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
