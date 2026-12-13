<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Cms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $order->update([
            'order_status' => $validated['order_status'],
            'payment_status' => $validated['payment_status'],
            // Keep the stored reference when the form does not send the field; an empty value clears it.
            'payment_reference' => array_key_exists('payment_reference', $validated)
                ? $validated['payment_reference']
                : $order->payment_reference,
            'paid_at' => $paidAt,
        ]);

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
