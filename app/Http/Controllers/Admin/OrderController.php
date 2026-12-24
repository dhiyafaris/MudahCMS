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
        $status = cms_query('status');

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
        $status = cms_query('status');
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
            'order_status_was' => ['nullable', 'string', 'max:30'],
            'payment_status_was' => ['nullable', 'string', 'max:30'],
        ]);

        // What the page showed when it was opened. Someone (or the hold timer) may have changed the order since.
        $was = [
            'order_status' => $validated['order_status_was'] ?? $order->order_status,
            'payment_status' => $validated['payment_status_was'] ?? $order->payment_status,
        ];
        $new = ['order_status' => $validated['order_status'], 'payment_status' => $validated['payment_status']];
        // Keep the stored reference when the form does not send the field; an empty value clears it.
        $details = array_key_exists('payment_reference', $validated) ? ['payment_reference' => $validated['payment_reference']] : [];
        // paid_at is only kept while the order is marked paid.
        $details['paid_at'] = $new['payment_status'] === Order::PAYMENT_PAID ? ($order->paid_at ?? now()) : null;
        $lowStock = [];
        $short = null;

        $saved = DB::transaction(function () use ($order, $was, $new, $details, &$lowStock, &$short): bool {
            // One conditional update, so an old tab or a double click cannot undo a newer change or
            // move the stock twice.
            if (Order::query()->whereKey($order->id)->where($was)->update($new + $details) === 0) {
                return false;
            }

            // Read again: another save may have changed what this order took since the page was opened.
            $fresh = Order::query()->findOrFail($order->id);
            // Cancelling puts the items back in stock; re-opening a cancelled order takes them again.
            $lines = (array) $fresh->items_json;
            $wasCancelled = $was['order_status'] === Order::STATUS_CANCELLED;
            $isCancelled = $new['order_status'] === Order::STATUS_CANCELLED;
            if ($isCancelled && ! $wasCancelled) {
                StockKeeper::giveBack($lines);
            } elseif ($wasCancelled && ! $isCancelled) {
                $short = StockKeeper::takeWhatIsLeft($lines);
                $lowStock = StockKeeper::markLowStock($lines);
                $fresh->update(['items_json' => $lines]);
            }
            if ($new !== $was) {
                $fresh->restartHold();
            }

            return true;
        }, 3);

        // A double click asks for what is already there: nothing to warn about.
        if (! $saved && $order->refresh()->only(array_keys($new)) !== $new) {
            return back()->with('error', __('cms.orders.changed_meanwhile', ['number' => $order->order_number]));
        }
        NotificationService::notifyLowStock($lowStock);

        return redirect()
            ->route('admin.orders.index')
            ->with('success', __('cms.orders.updated'))
            ->with('error', $short ? __('cms.orders.reopened_short', ['name' => $short->name, 'left' => (int) $short->stock_qty]) : null);
    }

    public function destroy(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            $fresh = Order::query()->lockForUpdate()->find($order->id);
            if (! $fresh) {
                return;
            }
            // An open, unpaid order still holds its stock: deleting it (a test or spam order) gives it
            // back. A completed or paid order's goods are sold, so deleting the record keeps stock as is.
            $deleted = Order::query()->whereKey($order->id)
                ->whereIn('order_status', [Order::STATUS_NEW, Order::STATUS_CONFIRMED])
                ->where('payment_status', '!=', Order::PAYMENT_PAID)
                ->delete();
            if ($deleted === 1) {
                StockKeeper::giveBack((array) $fresh->items_json);
            } else {
                $fresh->delete();
            }
        }, 3);

        return redirect()
            ->route('admin.orders.index')
            ->with('success', __('cms.orders.deleted'));
    }
}
