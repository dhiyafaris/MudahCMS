<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SecurityLog;
use App\Support\Cms;
use App\Support\Export\CsvExport;
use App\Support\NotificationService;
use App\Support\Shop\StockKeeper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        // Sites without a cron job still release stale holds when the owner looks at orders.
        Order::releaseExpiredHolds();
        $status = (string) $request->query('status', '');

        $orders = Order::query()
            ->when($status !== '', fn ($q) => $q->where('order_status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'selectedStatus' => $status,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $status = (string) $request->query('status', '');
        $user = $request->user();
        SecurityLog::record('orders_exported', 'info', $user, $user?->email, 'Exported orders as CSV'.($status !== '' ? " (status: {$status})" : '').'.');

        return CsvExport::download(
            'orders-'.Cms::localNow()->format('Y-m-d').'.csv',
            ['Order #', 'Date', 'Customer', 'Phone', 'Email', 'Address', 'Items', 'Currency', 'Total', 'Payment method', 'Payment status', 'Order status', 'Payment reference', 'Notes'],
            Order::query()->when($status !== '', fn ($q) => $q->where('order_status', $status)),
            fn (Order $o) => [
                $o->order_number,
                Cms::localTime($o->created_at)?->format('Y-m-d H:i'),
                $o->customer_name,
                $o->customer_phone,
                $o->customer_email,
                $o->customer_address,
                collect((array) $o->items_json)->map(fn ($i) => (int) ($i['qty'] ?? 1).'x '.($i['name'] ?? ''))->implode('; '),
                $o->currencySymbol(),
                number_format($o->total_sen / 100, 2, '.', ''),
                $o->payment_method,
                $o->payment_status,
                $o->order_status,
                $o->payment_reference,
                $o->notes,
            ],
        );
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

        $isCancelled = $validated['order_status'] === Order::STATUS_CANCELLED;
        $lowStock = [];

        DB::transaction(function () use ($order, $validated, $paidAt, $isCancelled, &$lowStock) {
            // Cancelling puts the items back in stock; re-opening a cancelled order takes them again.
            // The status is switched with a conditional update first, so a double submit (two tabs,
            // a double click) moves the stock only once.
            $lines = (array) $order->items_json;
            if ($isCancelled) {
                $switched = Order::query()->whereKey($order->id)
                    ->where('order_status', '!=', Order::STATUS_CANCELLED)
                    ->update(['order_status' => Order::STATUS_CANCELLED]);
                if ($switched === 1) {
                    StockKeeper::giveBack($lines);
                }
            } else {
                $switched = Order::query()->whereKey($order->id)
                    ->where('order_status', Order::STATUS_CANCELLED)
                    ->update(['order_status' => $validated['order_status']]);
                if ($switched === 1) {
                    StockKeeper::take($lines, allowShort: true);
                    $lowStock = StockKeeper::markLowStock($lines);
                }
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
        }, 3);
        NotificationService::notifyLowStock($lowStock);

        return redirect()
            ->route('admin.orders.index')
            ->with('success', __('cms.orders.updated'));
    }

    public function destroy(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            // An open, unpaid order still holds its stock: deleting it (a test or spam order) gives it
            // back. A completed or paid order's goods are sold, so deleting the record keeps stock as is.
            $deleted = Order::query()->whereKey($order->id)
                ->whereIn('order_status', [Order::STATUS_NEW, Order::STATUS_CONFIRMED])
                ->where('payment_status', '!=', Order::PAYMENT_PAID)
                ->delete();
            if ($deleted === 1) {
                StockKeeper::giveBack((array) $order->items_json);
            } else {
                $order->delete();
            }
        }, 3);

        return redirect()
            ->route('admin.orders.index')
            ->with('success', __('cms.orders.deleted'));
    }
}
