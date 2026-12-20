<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('cms.shop.status_title', ['number' => $order->order_number]) }} — {{ cms_setting('site_title', __('cms.app_name')) }}</title>
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
</head>
<body>
<div class="login-page">
    <main class="login-card" style="max-width:520px;">
        <p class="login-subtitle" style="margin-bottom:4px;">{{ cms_setting('site_title', __('cms.app_name')) }}</p>
        <h1 class="login-title">{{ __('cms.shop.status_title', ['number' => $order->order_number]) }}</h1>
        <p class="login-subtitle">{{ __('cms.shop.status_placed', ['date' => \App\Support\Cms::localTime($order->created_at)->format('Y-m-d H:i')]) }}</p>

        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
            <span class="badge {{ $order->order_status === 'cancelled' ? 'badge-danger' : ($order->order_status === 'completed' ? 'badge-success' : 'badge-primary') }}">
                {{ __('cms.shop.order_status_'.$order->order_status) }}
            </span>
            <span class="badge {{ $order->payment_status === 'paid' ? 'badge-success' : 'badge-warning' }}">
                {{ __('cms.shop.payment_status_'.$order->payment_status) }}
            </span>
        </div>

        <table class="admin-table" style="margin-bottom:16px;">
            <tbody>
                @foreach((array) $order->items_json as $item)
                    <tr>
                        <td>{{ (int) ($item['qty'] ?? 1) }} &times; {{ $item['name'] ?? '' }}</td>
                        <td style="text-align:right;">{{ $currency }} {{ number_format(((int) ($item['subtotal_sen'] ?? 0)) / 100, 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td><strong>{{ __('cms.orders.total') }}</strong></td>
                    <td style="text-align:right;"><strong>{{ $order->formattedTotal() }}</strong></td>
                </tr>
            </tbody>
        </table>

        @if($awaitingTransfer && $bank)
            <div style="border:1px solid var(--border);border-radius:10px;padding:14px;">
                <p style="margin-top:0;">{{ __('cms.shop.transfer_hint') }}</p>
                @if($bank['qr'] !== '')
                    <img src="{{ $bank['qr'] }}" alt="DuitNow QR" style="max-width:220px;width:100%;display:block;margin:0 auto 10px;">
                @endif
                @if($bank['name'] !== '')<div>{{ $bank['name'] }}</div>@endif
                @if($bank['account'] !== '')<div><strong>{{ $bank['account'] }}</strong></div>@endif
                @if($bank['holder'] !== '')<div>{{ $bank['holder'] }}</div>@endif
            </div>
        @endif

        <div style="margin-top:20px;text-align:center;">
            <a href="{{ route('home') }}">&larr; {{ __('cms.shop.status_back') }}</a>
        </div>
    </main>
</div>
</body>
</html>
