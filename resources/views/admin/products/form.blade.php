@extends('admin.layouts.app')

@section('title', $isEdit ? __('cms.products.edit_product') : __('cms.products.new_product'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $isEdit ? __('cms.products.edit_product') : __('cms.products.new_product') }}</h1>
        </div>
        <a href="{{ route('admin.products.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
    </div>

    <form method="POST" action="{{ $isEdit ? route('admin.products.update', $product) : route('admin.products.store') }}" data-save-bar>
        @csrf
        @if($isEdit)
            @method('PUT')
            <input type="hidden" name="edit_version" value="{{ $product->formEditVersion($errors) }}">
        @endif

        <div class="form-layout-sidebar">
            <div>
                <div class="card">
                    <div class="card-body">
                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label" for="name">{{ __('cms.products.field_name') }}</label>
                                <input id="name" type="text" name="name" value="{{ old('name', $product->name) }}" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="category">{{ __('cms.products.field_category') }}</label>
                                <input id="category" type="text" name="category" list="product-cat-list" value="{{ old('category', $product->category) }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => __('cms.products.badge_example')]) }}">
                                <datalist id="product-cat-list">
                                    @foreach($categories as $cat)
                                        <option value="{{ $cat }}"></option>
                                    @endforeach
                                </datalist>
                            </div>
                        </div>

                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label" for="price">{{ __('cms.products.field_price') }} ({{ $currency }})</label>
                                <input id="price" type="number" step="0.01" min="0" name="price" value="{{ old('price', $isEdit ? $product->priceDecimal() : '') }}" class="form-control" placeholder="49.90" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="compare_price">{{ __('cms.products.field_compare_price') }} ({{ $currency }})</label>
                                <input id="compare_price" type="number" step="0.01" min="0" name="compare_price" value="{{ old('compare_price', $isEdit ? $product->comparePriceDecimal() : '') }}" class="form-control" placeholder="69.90">
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="short_description">{{ __('cms.products.field_short_desc') }}</label>
                            <input id="short_description" type="text" name="short_description" value="{{ old('short_description', $product->short_description) }}" class="form-control" maxlength="300">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="description">{{ __('cms.products.field_description') }}</label>
                            <textarea id="description" name="description" class="form-textarea" rows="5">{{ old('description', $product->description) }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.products.field_stock_status') }}</h2>
                    </div>
                    <div class="card-body">
                        @if($isEdit)
                            <input type="hidden" name="stock_qty_was" value="{{ old('stock_qty_was', $product->stock_qty) }}">
                            <input type="hidden" name="stock_status_was" value="{{ old('stock_status_was', $product->stock_status) }}">
                        @endif
                        <div class="form-group">
                            <label class="form-label" for="stock_status">{{ __('cms.products.field_stock_status') }}</label>
                            <select id="stock_status" name="stock_status" class="form-select">
                                <option value="in_stock" {{ old('stock_status', $product->stock_status) === 'in_stock' ? 'selected' : '' }}>{{ __('cms.products.stock_in_stock') }}</option>
                                <option value="low_stock" {{ old('stock_status', $product->stock_status) === 'low_stock' ? 'selected' : '' }}>{{ __('cms.products.stock_low_stock') }}</option>
                                <option value="out_of_stock" {{ old('stock_status', $product->stock_status) === 'out_of_stock' ? 'selected' : '' }}>{{ __('cms.products.stock_out_of_stock') }}</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="stock_qty">{{ __('cms.products.field_stock_qty') }}</label>
                            <input id="stock_qty" type="number" min="0" name="stock_qty" value="{{ old('stock_qty', $product->stock_qty) }}" class="form-control">
                        </div>

                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                                <input type="checkbox" name="is_active" value="1" {{ cms_ticked('is_active', $product->is_active ?? true, 'stock_status') ? 'checked' : '' }}>
                                <span>{{ __('cms.status.active') }}</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;margin-top:8px;">
                                <input type="checkbox" name="is_featured" value="1" {{ cms_ticked('is_featured', $product->is_featured ?? false, 'stock_status') ? 'checked' : '' }}>
                                <span>{{ __('cms.products.featured') }}</span>
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width:100%;">
                            {{ $isEdit ? __('cms.common.save') : __('cms.common.create') }}
                        </button>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">{{ __('cms.gallery.field_image') }}</h2>
                    </div>
                    <div class="card-body" data-image-picker>
                        @php($imgVal = old('image_url', $product->image_url))
                        <input type="hidden" name="image_url" value="{{ $imgVal }}">
                        <div class="image-field-preview" data-image-preview {{ $imgVal ? '' : 'hidden' }}>
                            <img src="{{ $imgVal ? \App\Support\Cms::resolvePublicUrl($imgVal) : '' }}" alt="">
                        </div>
                        <div class="btn-group">
                            <button type="button" class="btn btn-secondary btn-sm" data-choose-image>{{ __('cms.common.choose_image') }}</button>
                            <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $imgVal ? '' : 'hidden' }}>{{ __('cms.common.remove_image') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection
