<?php

namespace App\Support\Shop;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Keeps product stock counts in step with orders. Products without a stock count are unlimited.
 */
final class StockKeeper
{
    /**
     * Take each line's quantity from stock. Call inside a transaction: on a short line it stops and
     * returns that product (with its current count), and the caller rolls back the lines already taken.
     * With $allowShort (an admin re-opening a cancelled order) the count stops at zero instead.
     *
     * @param  array<int, array<string, mixed>>  $lines  order items_json lines (product_id, qty)
     */
    public static function take(array $lines, bool $allowShort = false): ?Product
    {
        foreach (self::quantities($lines) as $productId => $qty) {
            $product = Product::query()->find($productId);
            if (! $product || $product->stock_qty === null) {
                continue;
            }

            if ($allowShort) {
                $product->stock_qty = max(0, $product->stock_qty - $qty);
                $product->save();
            } else {
                // One conditional UPDATE, so two buyers can never both take the last item.
                $taken = Product::query()
                    ->whereKey($productId)
                    ->where('stock_qty', '>=', $qty)
                    ->update(['stock_qty' => DB::raw('stock_qty - '.$qty)]);

                if ($taken === 0) {
                    return $product->refresh();
                }
            }

            Product::query()->whereKey($productId)->where('stock_qty', 0)
                ->update(['stock_status' => Product::STOCK_OUT_OF_STOCK]);
        }

        return null;
    }

    /**
     * Put a cancelled order's items back into stock.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function giveBack(array $lines): void
    {
        foreach (self::quantities($lines) as $productId => $qty) {
            Product::query()->whereKey($productId)->whereNotNull('stock_qty')->increment('stock_qty', $qty);
            Product::query()->whereKey($productId)
                ->where('stock_status', Product::STOCK_OUT_OF_STOCK)
                ->where('stock_qty', '>', 0)
                ->update(['stock_status' => Product::STOCK_LOW_STOCK]);
            Product::query()->whereKey($productId)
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
     * Quantities of the lines that track stock ('stock' flag, set at checkout since v1.1.3).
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
            $qty = (int) ($line['qty'] ?? 0);
            if ($id > 0 && $qty > 0) {
                $totals[$id] = ($totals[$id] ?? 0) + $qty;
            }
        }

        return $totals;
    }
}
