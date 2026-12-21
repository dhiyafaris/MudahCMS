@extends('admin.layouts.app')

@section('title', __('cms.gallery.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.gallery.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.gallery.subtitle') }}</p>
        </div>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary">
            {{ __('cms.nav.view_website') }} &#8599;
        </a>
    </div>

    @php
        $gs = $gallerySettings ?? \App\Support\Cms::gallerySettings();
    @endphp

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{!! cms_icon('sliders', 16) !!} {{ __('cms.gallery.settings_title') }}</h2>
        </div>
        <div class="card-body">
            <p style="margin-top:0;margin-bottom:16px;color:var(--text-muted);font-size:0.93rem;">
                {{ __('cms.gallery.settings_desc') }}
            </p>
            <form method="POST" action="{{ route('admin.gallery.settings') }}">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="gallery_columns">{{ __('cms.gallery.columns') }}</label>
                        <select id="gallery_columns" name="gallery_columns" class="form-select">
                            <option value="2" {{ (int) $gs['columns'] === 2 ? 'selected' : '' }}>2 {{ __('cms.gallery.cols_unit') }}</option>
                            <option value="3" {{ (int) $gs['columns'] === 3 ? 'selected' : '' }}>3 {{ __('cms.gallery.cols_unit') }} ({{ __('cms.common.default') }})</option>
                            <option value="4" {{ (int) $gs['columns'] === 4 ? 'selected' : '' }}>4 {{ __('cms.gallery.cols_unit') }}</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="gallery_aspect_ratio">{{ __('cms.gallery.aspect_ratio') }}</label>
                        <select id="gallery_aspect_ratio" name="gallery_aspect_ratio" class="form-select">
                            <option value="4/3" {{ $gs['aspect_ratio'] === '4/3' ? 'selected' : '' }}>4:3 — {{ __('cms.gallery.ratio_landscape') }}</option>
                            <option value="1/1" {{ $gs['aspect_ratio'] === '1/1' ? 'selected' : '' }}>1:1 — {{ __('cms.gallery.ratio_square') }}</option>
                            <option value="16/9" {{ $gs['aspect_ratio'] === '16/9' ? 'selected' : '' }}>16:9 — {{ __('cms.gallery.ratio_wide') }}</option>
                            <option value="3/4" {{ $gs['aspect_ratio'] === '3/4' ? 'selected' : '' }}>3:4 — {{ __('cms.gallery.ratio_portrait') }}</option>
                            <option value="auto" {{ $gs['aspect_ratio'] === 'auto' ? 'selected' : '' }}>{{ __('cms.gallery.ratio_auto') }}</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="gallery_gap">{{ __('cms.gallery.spacing') }}</label>
                        <select id="gallery_gap" name="gallery_gap" class="form-select">
                            <option value="compact" {{ $gs['gap'] === 'compact' ? 'selected' : '' }}>{{ __('cms.footer.size_compact') }}</option>
                            <option value="normal" {{ $gs['gap'] === 'normal' ? 'selected' : '' }}>{{ __('cms.footer.size_normal') }}</option>
                            <option value="spacious" {{ $gs['gap'] === 'spacious' ? 'selected' : '' }}>{{ __('cms.footer.size_spacious') }}</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="gallery_card_style">{{ __('cms.gallery.card_style') }}</label>
                        <select id="gallery_card_style" name="gallery_card_style" class="form-select">
                            <option value="bordered" {{ $gs['card_style'] === 'bordered' ? 'selected' : '' }}>{{ __('cms.design.card_bordered') }}</option>
                            <option value="elevated" {{ $gs['card_style'] === 'elevated' ? 'selected' : '' }}>{{ __('cms.design.card_elevated') }}</option>
                            <option value="minimal" {{ $gs['card_style'] === 'minimal' ? 'selected' : '' }}>{{ __('cms.gallery.style_minimal') }}</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="gallery_sort">{{ __('cms.gallery.sort_order') }}</label>
                        <select id="gallery_sort" name="gallery_sort" class="form-select">
                            <option value="manual" {{ $gs['sort'] === 'manual' ? 'selected' : '' }}>{{ __('cms.gallery.sort_manual') }}</option>
                            <option value="newest" {{ $gs['sort'] === 'newest' ? 'selected' : '' }}>{{ __('cms.gallery.sort_newest') }}</option>
                            <option value="oldest" {{ $gs['sort'] === 'oldest' ? 'selected' : '' }}>{{ __('cms.gallery.sort_oldest') }}</option>
                            <option value="title" {{ $gs['sort'] === 'title' ? 'selected' : '' }}>{{ __('cms.gallery.sort_title') }}</option>
                        </select>
                    </div>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:18px;margin-top:16px;padding-top:14px;border-top:1px solid var(--border-soft);">
                    <label class="form-check">
                        <input type="checkbox" name="gallery_show_filters" value="1" {{ $gs['show_filters'] ? 'checked' : '' }}>
                        <span>{{ __('cms.gallery.opt_filters') }}</span>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="gallery_show_category" value="1" {{ $gs['show_category'] ? 'checked' : '' }}>
                        <span>{{ __('cms.gallery.opt_category') }}</span>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="gallery_show_title" value="1" {{ $gs['show_title'] ? 'checked' : '' }}>
                        <span>{{ __('cms.gallery.opt_title') }}</span>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="gallery_show_caption" value="1" {{ $gs['show_caption'] ? 'checked' : '' }}>
                        <span>{{ __('cms.gallery.opt_caption') }}</span>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="gallery_hover_zoom" value="1" {{ $gs['hover_zoom'] ? 'checked' : '' }}>
                        <span>{{ __('cms.gallery.opt_hover_zoom') }}</span>
                    </label>
                    <label class="form-check">
                        <input type="checkbox" name="gallery_enable_lightbox" value="1" {{ $gs['enable_lightbox'] ? 'checked' : '' }}>
                        <span>{{ __('cms.gallery.opt_lightbox') }}</span>
                    </label>
                </div>

                <div style="margin-top:16px;">
                    <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.gallery.save_settings_btn') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.gallery.add_heading') }}</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.gallery.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="title">{{ __('cms.gallery.field_title') }}</label>
                        <input id="title" type="text" name="title" value="{{ old('title') }}" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="category">{{ __('cms.gallery.field_category') }}</label>
                        <input id="category" type="text" name="category" list="gallery-cat-list" value="{{ old('category') }}" class="form-control" placeholder="{{ __('cms.gallery.category_example') }}">
                        <datalist id="gallery-cat-list">
                            @foreach($categories as $cat)
                                <option value="{{ $cat }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </div>

                <div class="form-group" data-image-picker>
                    <label class="form-label" for="gallery-image-url">{{ __('cms.gallery.field_image') }}</label>
                    @php($imgVal = old('image_url', ''))
                    <input type="text" id="gallery-image-url" name="image_url" value="{{ $imgVal }}" class="form-control" placeholder="{{ __('cms.gallery.image_url_placeholder') }}" required style="margin-bottom:8px;">
                    <div class="image-field-preview" data-image-preview style="max-width:240px;" {{ $imgVal ? '' : 'hidden' }}>
                        <img src="{{ $imgVal ? \App\Support\Cms::resolvePublicUrl($imgVal) : '' }}" alt="{{ __('cms.common.preview') }}">
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-secondary btn-sm" data-choose-image>{{ __('cms.common.choose_image') }}</button>
                        <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $imgVal ? '' : 'hidden' }}>{{ __('cms.common.remove_image') }}</button>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="caption">{{ __('cms.gallery.field_caption') }}</label>
                        <input id="caption" type="text" name="caption" value="{{ old('caption') }}" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="sort_order">{{ __('cms.gallery.field_order') }}</label>
                        <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', 0) }}" class="form-control" min="0">
                    </div>
                </div>

                <input type="hidden" name="is_published" value="1">
                <button type="submit" class="btn btn-primary">{{ __('cms.common.create') }}</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.gallery.title') }} ({{ $items->total() }})</h2>
            @if(!empty($categories))
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    <a href="{{ route('admin.gallery.index') }}" class="btn {{ $selectedCategory === '' ? 'btn-primary' : 'btn-secondary' }} btn-sm">{{ __('cms.common.all') }}</a>
                    @foreach($categories as $cat)
                        <a href="{{ route('admin.gallery.index', ['category' => $cat]) }}" class="btn {{ $selectedCategory === $cat ? 'btn-primary' : 'btn-secondary' }} btn-sm">{{ $cat }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="card-body">
            @if($items->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.gallery.empty') }}</p>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px;">
                    @foreach($items as $item)
                        <div style="border:1px solid var(--border);border-radius:12px;overflow:hidden;background:#fff;display:flex;flex-direction:column;">
                            @if($item->resolvedImageUrl() !== '')
                                <img src="{{ $item->resolvedImageUrl() }}" alt="{{ $item->title }}" style="width:100%;height:155px;object-fit:cover;background:#f8fafc;">
                            @else
                                <div style="height:155px;display:flex;align-items:center;justify-content:center;padding:16px;text-align:center;background:#f8fafc;color:var(--text-muted);font-size:0.86rem;">{{ __('cms.gallery.file_missing') }}</div>
                            @endif
                            <div style="padding:12px;flex:1;display:flex;flex-direction:column;gap:6px;">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;">
                                    <strong>{{ $item->title }}</strong>
                                    <span class="badge {{ $item->is_published ? 'badge-success' : 'badge-warning' }}" style="font-size:11px;">
                                        {{ $item->is_published ? __('cms.status.published') : __('cms.status.draft') }}
                                    </span>
                                </div>
                                @if($item->category)
                                    <span class="badge badge-neutral" style="align-self:flex-start;">{{ $item->category }}</span>
                                @endif
                                @if($item->caption)
                                    <p style="margin:0;font-size:0.84rem;color:var(--text-muted);">{{ $item->caption }}</p>
                                @endif

                                <details style="margin-top:6px;border-top:1px solid var(--border-soft);padding-top:8px;">
                                    <summary style="cursor:pointer;font-size:13px;font-weight:700;color:var(--primary);">{{ __('cms.common.edit') }}</summary>
                                    <form method="POST" action="{{ route('admin.gallery.update', $item) }}" style="margin-top:10px;display:grid;gap:8px;">
                                        @csrf
                                        @method('PUT')
                                        <input type="text" name="title" value="{{ $item->title }}" class="form-control" style="padding:7px 10px;font-size:13.5px;" required placeholder="{{ __('cms.gallery.field_title') }}">
                                        <input type="text" name="category" value="{{ $item->category }}" list="gallery-cat-list" class="form-control" style="padding:7px 10px;font-size:13.5px;" placeholder="{{ __('cms.gallery.field_category') }}">
                                        <input type="text" name="image_url" value="{{ $item->image_url }}" class="form-control" style="padding:7px 10px;font-size:13.5px;" required>
                                        <input type="text" name="caption" value="{{ $item->caption }}" class="form-control" style="padding:7px 10px;font-size:13.5px;" placeholder="{{ __('cms.gallery.field_caption') }}">
                                        <div style="display:flex;gap:8px;align-items:center;">
                                            <input type="number" name="sort_order" value="{{ $item->sort_order }}" class="form-control" style="width:80px;padding:7px 10px;font-size:13.5px;" min="0">
                                            <label class="form-check" style="margin:0;font-size:13px;">
                                                <input type="checkbox" name="is_published" value="1" {{ $item->is_published ? 'checked' : '' }}>
                                                <span>{{ __('cms.status.published') }}</span>
                                            </label>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.common.save') }}</button>
                                    </form>
                                </details>

                                <div style="margin-top:auto;padding-top:8px;">
                                    <form method="POST" action="{{ route('admin.gallery.destroy', $item) }}" data-confirm="{{ __('cms.common.confirm_delete') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:16px;">{{ $items->links() }}</div>
            @endif
        </div>
    </div>
@endsection
