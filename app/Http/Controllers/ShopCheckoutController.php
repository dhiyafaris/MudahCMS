<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TrustConfiguredProxies;
use App\Models\Order;
use App\Models\Product;
use App\Support\Cms;
use App\Support\NotificationService;
use App\Support\Payments\PaymentManager;
use App\Support\Shop\CheckoutRefused;
use App\Support\Shop\StockKeeper;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Handles Basic E-Commerce Cart Checkout with strict server-side price calculation.
 */
class ShopCheckoutController extends Controller
{
    public function checkout(Request $request): JsonResponse
    {
        // Honeypot: bots fill the hidden field that people never see.
        if (filled($request->input('_hp_website'))) {
            return response()->json(['ok' => false, 'message' => __('cms.shop.invalid_submission')], 422);
        }

        $availableMethods = array_keys(PaymentManager::availableMethods());
        if ($availableMethods === [] || ! Cms::moduleEnabled('shop')) {
            return response()->json(['ok' => false, 'message' => __('cms.shop.checkout_closed')], 422);
        }

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:140'],
            'customer_phone' => ['required', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', 'string', Rule::in($availableMethods)],
            'checkout_key' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        // The same product sent on several lines becomes one line.
        $quantities = [];
        foreach ($validated['items'] as $entry) {
            $id = (int) $entry['product_id'];
            $quantities[$id] = min(99, ($quantities[$id] ?? 0) + (int) $entry['qty']);
        }

        $key = Schema::hasColumn('orders', 'checkout_key') ? ($validated['checkout_key'] ?? null) : null;
        $placedBy = Schema::hasColumn('orders', 'placed_by') ? $this->visitorKey((string) $request->ip()) : null;

        try {
            // Two buyers at the same moment can make SQLite report "database is locked"; retry.
            Order::releaseExpiredHolds();
            $order = DB::transaction(fn () => self::placedWith($key) ?? $this->placeOrder($quantities, $validated, $key, $placedBy), 3);
        } catch (CheckoutRefused $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (UniqueConstraintViolationException $e) {
            // The same order arrived twice at the same moment and the other one was saved first.
            $order = self::placedWith($key) ?? throw $e;
        }

        // The order is saved from here on: a problem below is logged, never shown as a failed order.
        $statusUrl = null;
        if ($order->wasRecentlyCreated) {
            rescue(fn () => NotificationService::notifyNewOrder($order));
            rescue(fn () => NotificationService::notifyLowStock(StockKeeper::markLowStock((array) $order->items_json)));
            $statusUrl = rescue(fn () => $order->issueStatusLink());
            rescue(fn () => NotificationService::sendOrderReceipt($order, $statusUrl));
        }

        return response()->json([
            'ok' => true,
            'order_number' => $order->order_number,
            'total_sen' => $order->total_sen,
            'total_formatted' => $order->formattedTotal(),
            'payment' => PaymentManager::initiate($order),
            'status_url' => $statusUrl,
            'message' => __('cms.shop.order_placed', ['number' => $order->order_number]),
        ]);
    }

    /**
     * Tells visitors apart without storing their address. Null when the address is a proxy's own
     * (Cloudflare without TRUSTED_PROXIES in .env): every buyer shares it, so counting orders by it
     * would turn real customers away.
     */
    private function visitorKey(string $ip): ?string
    {
        if ($ip === '' || IpUtils::isPrivateIp($ip) || IpUtils::checkIp($ip, TrustConfiguredProxies::CLOUDFLARE_RANGES)) {
            return null;
        }

        return hash_hmac('sha256', 'order|'.$ip, (string) config('app.key'));
    }

    /**
     * Prices come from the database, never the browser. Runs in a transaction: a refusal rolls back any stock taken.
     *
     * @param  array<int, int>  $quantities  product id => quantity
     * @param  array<string, mixed>  $validated
     */
    private function placeOrder(array $quantities, array $validated, ?string $key, ?string $placedBy): Order
    {
        $products = Product::query()
            ->whereIn('id', array_keys($quantities))
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $lineItems = [];
        $subtotalSen = 0;

        foreach ($quantities as $productId => $qty) {
            /** @var Product|null $product */
            $product = $products->get($productId);
            if (! $product || ! $product->isAvailable()) {
                throw new CheckoutRefused(__('cms.shop.product_unavailable'));
            }

            $lineTotal = $product->price_sen * $qty;
            $subtotalSen += $lineTotal;

            $lineItems[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'price_sen' => $product->price_sen,
                'qty' => $qty,
                'subtotal_sen' => $lineTotal,
                // This line took stock, so cancelling the order may give it back. Orders from
                // before v1.1.3 never took stock and have no flag.
                'stock' => $product->stock_qty !== null,
            ];
        }

        $short = StockKeeper::take($lineItems);
        if ($short) {
            throw new CheckoutRefused(__('cms.shop.not_enough_stock', ['name' => $short->name, 'left' => (int) $short->stock_qty]));
        }

        // Only orders that take counted stock can block other buyers.
        $placedBy = in_array(true, array_column($lineItems, 'stock'), true) ? $placedBy : null;
        if ($placedBy !== null && Order::tooManyHolds($placedBy)) {
            throw new CheckoutRefused(__('cms.shop.too_many_open_orders'));
        }

        return Order::create([
            'order_number' => Order::generateOrderNumber(),
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => trim($validated['customer_phone']),
            'customer_email' => ! empty($validated['customer_email']) ? trim((string) $validated['customer_email']) : null,
            'customer_address' => ! empty($validated['customer_address']) ? trim((string) $validated['customer_address']) : null,
            'notes' => ! empty($validated['notes']) ? trim((string) $validated['notes']) : null,
            'items_json' => $lineItems,
            'subtotal_sen' => $subtotalSen,
            'total_sen' => $subtotalSen,
            // The shop's own currency at the time of the order, so a later change does not relabel it.
            'currency' => mb_substr((string) Cms::setting('shop_currency', 'RM'), 0, 10) ?: 'RM',
            'payment_method' => $validated['payment_method'],
            'payment_status' => $validated['payment_method'] === 'duitnow_qr'
                ? Order::PAYMENT_PENDING
                : Order::PAYMENT_UNPAID,
            'order_status' => Order::STATUS_NEW,
        ] + ($key === null ? [] : ['checkout_key' => $key]) + ($placedBy === null ? [] : ['placed_by' => $placedBy]));
    }

    /**
     * The order this cart already placed, when the same order is sent again. A cancelled one gives up
     * its key, so sending it again places a new order.
     */
    private static function placedWith(?string $key): ?Order
    {
        if ($key === null) {
            return null;
        }
        Order::query()->where('checkout_key', $key)->where('order_status', Order::STATUS_CANCELLED)->update(['checkout_key' => null]);

        return Order::query()->where('checkout_key', $key)->first();
    }
}
