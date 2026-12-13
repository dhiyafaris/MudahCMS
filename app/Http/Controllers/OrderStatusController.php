<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Cms;
use Illuminate\Http\Response;

/**
 * The buyer's secret order status page. Shows the order and how to pay, never the buyer's
 * name, phone, email or address, so a forwarded link leaks nothing personal.
 */
class OrderStatusController extends Controller
{
    public function show(string $number, string $token): Response
    {
        $order = Order::query()->where('order_number', $number)->first();
        abort_unless($order && $order->statusLinkMatches($token), 404);

        $currency = (string) Cms::setting('shop_currency', 'RM');
        $awaitingTransfer = $order->payment_method === 'duitnow_qr'
            && ! in_array($order->payment_status, [Order::PAYMENT_PAID, Order::PAYMENT_REFUNDED], true)
            && $order->order_status !== Order::STATUS_CANCELLED;

        return response()
            ->view('shop.order-status', [
                'order' => $order,
                'currency' => $currency,
                'awaitingTransfer' => $awaitingTransfer,
                'bank' => $awaitingTransfer ? [
                    'qr' => Cms::resolvePublicUrl((string) Cms::setting('shop_duitnow_qr', '')),
                    'name' => (string) Cms::setting('shop_bank_name', ''),
                    'account' => (string) Cms::setting('shop_bank_account', ''),
                    'holder' => (string) Cms::setting('shop_bank_holder', ''),
                ] : null,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }
}
