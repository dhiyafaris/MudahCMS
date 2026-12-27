<?php

namespace App\Models;

use App\Models\Concerns\GoesToTrash;
use App\Models\Concerns\HasEditVersion;
use App\Support\Cms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    use GoesToTrash, HasEditVersion;

    public const STOCK_IN_STOCK = 'in_stock';

    public const STOCK_LOW_STOCK = 'low_stock';

    public const STOCK_OUT_OF_STOCK = 'out_of_stock';

    /** Settings > Shop "Low stock at": default count at or below which a product is low. */
    public const LOW_STOCK_DEFAULT = 3;

    protected $fillable = [
        'name',
        'slug',
        'category',
        'price_sen',
        'compare_price_sen',
        'image_url',
        'short_description',
        'description',
        'stock_status',
        'stock_qty',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    /** Orders change the stock on their own; the product form handles that by itself. */
    protected function notPartOfEditVersion(): array
    {
        return ['stock_qty', 'stock_status'];
    }

    protected function casts(): array
    {
        return [
            'price_sen' => 'integer',
            'compare_price_sen' => 'integer',
            'stock_qty' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function hiddenValues(): array
    {
        return ['is_active' => false];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderByDesc('id');
    }

    public static function lowStockThreshold(): int
    {
        return max(0, (int) Cms::setting('shop_low_stock', (string) self::LOW_STOCK_DEFAULT));
    }

    public static function stockStatusFor(int $qty): string
    {
        return match (true) {
            $qty <= 0 => self::STOCK_OUT_OF_STOCK,
            $qty <= self::lowStockThreshold() => self::STOCK_LOW_STOCK,
            default => self::STOCK_IN_STOCK,
        };
    }

    public function isAvailable(): bool
    {
        // A counted stock of 0 is sold out whatever the status says.
        return $this->is_active && $this->stock_status !== self::STOCK_OUT_OF_STOCK
            && ($this->stock_qty === null || $this->stock_qty > 0);
    }

    public function formattedPrice(string $currency = 'RM'): string
    {
        return $currency.' '.number_format($this->price_sen / 100, 2);
    }

    public function formattedComparePrice(string $currency = 'RM'): string
    {
        if (! $this->compare_price_sen || $this->compare_price_sen <= $this->price_sen) {
            return '';
        }

        return $currency.' '.number_format($this->compare_price_sen / 100, 2);
    }

    public function priceDecimal(): string
    {
        return number_format($this->price_sen / 100, 2, '.', '');
    }

    public function comparePriceDecimal(): string
    {
        return $this->compare_price_sen ? number_format($this->compare_price_sen / 100, 2, '.', '') : '';
    }

    public function resolvedImageUrl(): string
    {
        // A deleted file would show as a broken image, so the card shows its plain fallback instead
        if (! $this->image_url || Cms::uploadIsMissing($this->image_url)) {
            return '';
        }

        return Cms::resolvePublicUrl($this->image_url);
    }

    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $counter = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
