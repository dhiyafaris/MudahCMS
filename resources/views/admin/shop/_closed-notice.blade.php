{{-- Shown where the owner works on the shop when visitors cannot order: no way to pay is set up. --}}
@if(\App\Support\Cms::moduleEnabled('shop')
    && \Illuminate\Support\Facades\Schema::hasTable('products')
    && \App\Models\Product::query()->where('is_active', true)->exists()
    && \App\Support\Payments\PaymentManager::availableMethods() === [])
    <div class="alert alert-warning" role="status">
        {{ __('cms.shop.closed_admin') }}
        <a href="{{ route('admin.settings.edit') }}#shop-settings">{{ __('cms.nav.settings') }}</a>
    </div>
@endif
