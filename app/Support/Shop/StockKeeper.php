<?php

namespace App\Support\Shop;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps product stock counts in step with orders. Products without a stock count are unlimited.
 */
final class StockKeeper
{
    /**
     * Take each line's quantity from stock. Call inside a transaction: on a short line it stops and
     * returns that product (with its current count), and the caller rolls back the lines already taken.
     *
     * @param  array<int, array<string, mixed>>  $lines  order items_json lines (product_id, qty)
     */
    public static function take(array $lines): ?Product
    {
        foreach (self::quantities($lines) as $productId => $qty) {
            $product = self::products()->find($productId);
            if (! $product || $product->stock_qty === null) {
                continue;
            }

            // One conditional UPDATE, so two buyers can never both take the last item.
            $taken = self::products()
                ->whereKey($productId)
                ->where('stock_qty', '>=', $qty)
                ->update(['stock_qty' => DB::raw('stock_qty - '.$qty)]);

            if ($taken === 0) {
                return $product->refresh();
            }
            self::markSoldOut($productId);
        }

        return null;
    }

    /**
     * For an admin re-opening a cancelled order: takes what is left of each line, even when that is
     * less than was ordered, and returns the first product that ran short. Each line gets a 'taken'
     * count to save with the order, so cancelling it again gives back no more than this. Call inside
     * a transaction.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function takeWhatIsLeft(array &$lines): ?Product
    {
        $short = null;
        foreach ($lines as &$line) {
            unset($line['taken']);
            foreach (self::quantities([$line]) as $productId => $qty) {
                $product = self::products()->lockForUpdate()->find($productId);
                $line['taken'] = $product?->stock_qty === null ? 0 : max(0, min($qty, $product->stock_qty));
                if ($line['taken'] > 0) {
                    self::products()->whereKey($productId)->decrement('stock_qty', $line['taken']);
                    self::markSoldOut($productId);
                }
                if ($product?->stock_qty !== null && $line['taken'] < $qty) {
                    $short ??= $product;
                }
            }
        }

        return $short;
    }

    /** Orders count for a product in the Trash too, so its stock is right if it is put back. */
    private static function products(): Builder
    {
        return Product::withTrash();
    }

    private static function markSoldOut(int $productId): void
    {
        self::products()->whereKey($productId)->where('stock_qty', 0)
            ->update(['stock_status' => Product::STOCK_OUT_OF_STOCK]);
    }

    /**
     * Put a cancelled order's items back into stock. A product that had sold out goes back on sale;
     * one marked "Out of Stock" by hand, with stock still left, stays that way.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function giveBack(array $lines): void
    {
        foreach (self::quantities($lines) as $productId => $qty) {
            $soldOut = self::products()->whereKey($productId)
                ->where('stock_status', Product::STOCK_OUT_OF_STOCK)
                ->where('stock_qty', '<=', 0)
                ->update(['stock_qty' => DB::raw('stock_qty + '.$qty), 'stock_status' => Product::STOCK_LOW_STOCK]);
            if ($soldOut === 0) {
                self::products()->whereKey($productId)->whereNotNull('stock_qty')->increment('stock_qty', $qty);
            }
            self::products()->whereKey($productId)
                ->where('stock_status', Product::STOCK_LOW_STOCK)
                ->where('stock_qty', '>', Product::lowStockThreshold())
                ->update(['stock_status' => Product::STOCK_IN_STOCK]);
        }
    }

    /**
     * After an order: products the order took to the low-stock count or below are marked Low
     * Stock and returned, so the owner can be told once (only when the count was above the
     * threshold before this order).
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<Product>
     */
    public static function markLowStock(array $lines): array
    {
        $threshold = Product::lowStockThreshold();
        $crossed = [];
        foreach (self::quantities($lines) as $productId => $qty) {
            $product = Product::query()->find($productId);
            if (! $product || $product->stock_qty === null || $product->stock_qty > $threshold) {
                continue;
            }
            if ($product->stock_qty > 0 && $product->stock_status === Product::STOCK_IN_STOCK) {
                $product->forceFill(['stock_status' => Product::STOCK_LOW_STOCK])->save();
            }
            if ($product->stock_qty + $qty > $threshold) {
                $crossed[] = $product;
            }
        }

        return $crossed;
    }

    /**
     * Quantities of the lines that track stock ('stock' flag, set at checkout since v1.1.3). A
     * re-opened order may have taken less than was ordered ('taken').
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, int> product id => total quantity
     */
    private static function quantities(array $lines): array
    {
        $totals = [];
        foreach ($lines as $line) {
            if (empty($line['stock'])) {
                continue;
            }
            $id = (int) ($line['product_id'] ?? 0);
            $qty = (int) ($line['taken'] ?? $line['qty'] ?? 0);
            if ($id > 0 && $qty > 0) {
                $totals[$id] = ($totals[$id] ?? 0) + $qty;
            }
        }

        return $totals;
    }
}
