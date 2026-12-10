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

        $paidAt = $order->paid_at;
        if ($validated['payment_status'] === Order::PAYMENT_PAID && ! $paidAt) {
            $paidAt = now();
        }

        $order->update([
            'order_status' => $validated['order_status'],
            'payment_status' => $validated['payment_status'],
            'payment_reference' => $validated['payment_reference'] ?: $order->payment_reference,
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
