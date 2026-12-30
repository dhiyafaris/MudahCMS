@extends('admin.layouts.app')

@section('title', __('cms.products.title'))

@section('content')
    @include('admin.shop._closed-notice')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.products.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.products.subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary">{{ __('cms.nav.orders') }}</a>
            @include('admin.trash._link', ['type' => 'products'])
            <a href="{{ route('admin.products.create') }}" class="btn btn-primary">+ {{ __('cms.products.new_product') }}</a>
        </div>
    </div>

    @if($shownOn !== null)
        @include('admin.products._shown-on')
    @endif

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.products.title') }} ({{ $products->total() }})</h2>
        </div>

        @if($products->isEmpty())
            <div class="card-body">
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.products.empty') }}</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('cms.products.field_name') }}</th>
                            <th>{{ __('cms.products.field_category') }}</th>
                            <th>{{ __('cms.products.field_price') }}</th>
                            <th>{{ __('cms.products.field_stock_status') }}</th>
                            <th>{{ __('cms.common.status') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($products as $product)
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        @if($product->resolvedImageUrl())
                                            <img src="{{ $product->resolvedImageUrl() }}" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:8px;background:#f1f5f9;">
                                        @endif
                                        <div>
                                            <strong>{{ $product->name }}</strong>
                                            @if($product->short_description)
                                                <div style="font-size:0.82rem;color:var(--text-muted);max-width:260px;">{{ $product->short_description }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $product->category ?: '—' }}</td>
                                <td>
                                    <strong>{{ $product->formattedPrice($currency) }}</strong>
                                    @if($product->formattedComparePrice($currency))
                                        <div style="font-size:0.8rem;color:var(--text-muted);text-decoration:line-through;">{{ $product->formattedComparePrice($currency) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @php($stockBadge = $product->stock_status === 'out_of_stock' ? 'badge-danger' : ($product->stock_status === 'low_stock' ? 'badge-warning' : 'badge-success'))
                                    <span class="badge {{ $stockBadge }}">
                                        {{ __('cms.products.stock_'.$product->stock_status) }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge {{ $product->is_active ? 'badge-success' : 'badge-neutral' }}">
                                        {{ $product->is_active ? __('cms.status.active') : __('cms.status.inactive') }}
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-secondary btn-sm">{{ __('cms.common.edit') }}</a>
                                        <form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="{{ __('cms.trash.confirm_move') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.trash.move') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body">{{ $products->links() }}</div>
        @endif
    </div>
@endsection
