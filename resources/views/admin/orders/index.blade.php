@extends('admin.layouts.app')

@section('title', __('cms.orders.title'))

@section('content')
    @include('admin.shop._closed-notice')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.orders.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.orders.subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.orders.export', array_filter(['status' => $selectedStatus])) }}" class="btn btn-secondary">{!! cms_icon('download', 15) !!} {{ __('cms.common.export_csv') }}</a>
            <a href="{{ route('admin.products.index') }}" class="btn btn-secondary">{{ __('cms.nav.products') }}</a>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.orders.title') }} ({{ $orders->total() }})</h2>
        </div>

        @if($orders->isEmpty())
            <div class="card-body">
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.orders.empty') }}</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('cms.orders.order_number') }}</th>
                            <th>{{ __('cms.orders.customer') }}</th>
                            <th>{{ __('cms.orders.items') }}</th>
                            <th>{{ __('cms.orders.total') }}</th>
                            <th>{{ __('cms.orders.payment') }} / {{ __('cms.orders.status') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($orders as $order)
                            <tr>
                                <td>
                                    <strong>{{ $order->order_number }}</strong>
                                    <div style="font-size:0.8rem;color:var(--text-muted);">{{ \App\Support\Cms::localTime($order->created_at)->format('d M Y, H:i') }}</div>
                                </td>
                                <td>
                                    <strong>{{ $order->customer_name }}</strong>
                                    <div style="font-size:0.84rem;">{{ $order->customer_phone }}</div>
                                    @if($order->customer_address)
                                        <div style="font-size:0.8rem;color:var(--text-muted);max-width:220px;">{{ $order->customer_address }}</div>
                                    @endif
                                    @if($order->notes)
                                        <div style="font-size:0.8rem;color:#b45309;">{{ __('cms.orders.note_prefix', ['note' => $order->notes]) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <ul style="margin:0;padding-left:16px;font-size:0.86rem;">
                                        @foreach((array) $order->items_json as $item)
                                            <li>{{ $item['name'] ?? __('cms.orders.item_fallback') }} &times;{{ $item['qty'] ?? 1 }}</li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td>
                                    <strong>{{ $order->formattedTotal() }}</strong>
                                    <div style="font-size:0.78rem;color:var(--text-muted);">{{ strtoupper($order->payment_method) }}</div>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('admin.orders.update-status', $order) }}" style="display:flex;flex-direction:column;gap:6px;min-width:170px;">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="payment_status_was" value="{{ $order->payment_status }}">
                                        <input type="hidden" name="order_status_was" value="{{ $order->order_status }}">
                                        <select name="payment_status" class="form-select" style="padding:4px 8px;font-size:0.84rem;">
                                            @foreach(['unpaid', 'pending_verification', 'paid', 'failed', 'refunded'] as $ps)
                                                <option value="{{ $ps }}" {{ $order->payment_status === $ps ? 'selected' : '' }}>
                                                    {{ __('cms.orders.pay_prefix', ['status' => __('cms.shop.payment_status_'.$ps)]) }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <select name="order_status" class="form-select" style="padding:4px 8px;font-size:0.84rem;">
                                            @foreach(['new', 'confirmed', 'completed', 'cancelled'] as $os)
                                                <option value="{{ $os }}" {{ $order->order_status === $os ? 'selected' : '' }}>
                                                    {{ __('cms.orders.order_prefix', ['status' => __('cms.shop.order_status_'.$os)]) }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.common.update') }}</button>
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('admin.orders.destroy', $order) }}" data-confirm="{{ __('cms.orders.confirm_delete') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body">{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
