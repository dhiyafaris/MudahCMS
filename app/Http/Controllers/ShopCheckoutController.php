<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Support\Cms;
use App\Support\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Handles Basic E-Commerce Cart Checkout with strict server-side price calculation.
 */
class ShopCheckoutController extends Controller
{
    public function checkout(Request $request): JsonResponse
    {
        $availableMethods = array_keys(PaymentManager::availableMethods());

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:140'],
            'customer_phone' => ['required', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required', 'string', Rule::in($availableMethods)],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        // Honeypot check (bots fill hidden website field)
        if (filled($request->input('hp_website'))) {
            return response()->json(['ok' => false, 'message' => 'Invalid submission.'], 422);
        }

        $requestedIds = collect($validated['items'])->pluck('product_id')->unique()->all();
        $products = Product::query()
            ->whereIn('id', $requestedIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $lineItems = [];
        $subtotalSen = 0;

        foreach ($validated['items'] as $entry) {
            /** @var Product|null $product */
            $product = $products->get((int) $entry['product_id']);
            if (! $product || ! $product->isAvailable()) {
                return response()->json([
                    'ok' => false,
                    'message' => __('cms.shop.product_unavailable'),
                ], 422);
            }

            $qty = (int) $entry['qty'];
            $lineTotal = $product->price_sen * $qty;
            $subtotalSen += $lineTotal;

            $lineItems[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'price_sen' => $product->price_sen,
                'qty' => $qty,
                'subtotal_sen' => $lineTotal,
            ];
        }

        $paymentStatus = $validated['payment_method'] === 'duitnow_qr'
            ? Order::PAYMENT_PENDING
            : Order::PAYMENT_UNPAID;

        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'customer_name' => trim($validated['customer_name']),
            'customer_phone' => trim($validated['customer_phone']),
            'customer_email' => ! empty($validated['customer_email']) ? trim((string) $validated['customer_email']) : null,
            'customer_address' => ! empty($validated['customer_address']) ? trim((string) $validated['customer_address']) : null,
            'notes' => ! empty($validated['notes']) ? trim((string) $validated['notes']) : null,
            'items_json' => $lineItems,
            'subtotal_sen' => $subtotalSen,
            'total_sen' => $subtotalSen,
            'currency' => 'MYR',
            'payment_method' => $validated['payment_method'],
            'payment_status' => $paymentStatus,
            'order_status' => Order::STATUS_NEW,
        ]);

        \App\Support\NotificationService::notifyNewOrder($order);

        $currency = (string) Cms::setting('shop_currency', 'RM');
        $paymentPayload = PaymentManager::initiate($order);

        return response()->json([
            'ok' => true,
            'order_number' => $order->order_number,
            'total_sen' => $order->total_sen,
            'total_formatted' => $order->formattedTotal($currency),
            'payment' => $paymentPayload,
            'message' => __('cms.shop.order_placed', ['number' => $order->order_number]),
        ]);
    }
}
