<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Cms;
use App\Support\Shop\StockKeeper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');

        $orders = Order::query()
            ->when($status !== '', fn ($q) => $q->where('order_status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'selectedStatus' => $status,
            'currency' => (string) Cms::setting('shop_currency', 'RM'),
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'order_status' => ['required', Rule::in([
                Order::STATUS_NEW,
                Order::STATUS_CONFIRMED,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])],
            'payment_status' => ['required', Rule::in([
                Order::PAYMENT_UNPAID,
                Order::PAYMENT_PENDING,
                Order::PAYMENT_PAID,
                Order::PAYMENT_FAILED,
                Order::PAYMENT_REFUNDED,
            ])],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ]);

        // paid_at is only kept while the order is marked paid.
        $paidAt = $validated['payment_status'] === Order::PAYMENT_PAID
            ? ($order->paid_at ?? now())
            : null;

        $wasCancelled = $order->order_status === Order::STATUS_CANCELLED;
        $isCancelled = $validated['order_status'] === Order::STATUS_CANCELLED;

        DB::transaction(function () use ($order, $validated, $paidAt, $wasCancelled, $isCancelled) {
            // Cancelling puts the items back in stock; re-opening a cancelled order takes them again.
            if (! $wasCancelled && $isCancelled) {
                StockKeeper::giveBack((array) $order->items_json);
            } elseif ($wasCancelled && ! $isCancelled) {
                StockKeeper::take((array) $order->items_json, allowShort: true);
            }

            $order->update([
                'order_status' => $validated['order_status'],
                'payment_status' => $validated['payment_status'],
                // Keep the stored reference when the form does not send the field; an empty value clears it.
                'payment_reference' => array_key_exists('payment_reference', $validated)
                    ? $validated['payment_reference']
                    : $order->payment_reference,
                'paid_at' => $paidAt,
            ]);
        });

        return redirect()
            ->route('admin.orders.index')
            ->with('success', __('cms.orders.updated'));
    }

    public function destroy(Order $order): RedirectResponse
    {
        $order->delete();

        return redirect()
            ->route('admin.orders.index')
            ->with('success', __('cms.orders.deleted'));
    }
}
