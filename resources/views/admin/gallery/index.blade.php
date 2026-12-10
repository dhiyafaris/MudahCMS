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
                        <input id="category" type="text" name="category" list="gallery-cat-list" value="{{ old('category') }}" class="form-control" placeholder="Branding">
                        <datalist id="gallery-cat-list">
                            @foreach($categories as $cat)
                                <option value="{{ $cat }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </div>

                <div class="form-group" data-image-picker>
                    <label class="form-label">{{ __('cms.gallery.field_image') }}</label>
                    @php($imgVal = old('image_url', ''))
                    <input type="text" name="image_url" value="{{ $imgVal }}" class="form-control" placeholder="/uploads/... or pick from Media Library" required style="margin-bottom:8px;">
                    <div class="image-field-preview" data-image-preview style="max-width:240px;" {{ $imgVal ? '' : 'hidden' }}>
                        <img src="{{ $imgVal }}" alt="Preview">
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
        </div>
        <div class="card-body">
            @if($items->isEmpty())
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.gallery.empty') }}</p>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:16px;">
                    @foreach($items as $item)
                        <div style="border:1px solid var(--border);border-radius:12px;overflow:hidden;background:#fff;display:flex;flex-direction:column;">
                            <img src="{{ $item->resolvedImageUrl() }}" alt="{{ $item->title }}" style="width:100%;height:150px;object-fit:cover;background:#f8fafc;">
                            <div style="padding:12px;flex:1;display:flex;flex-direction:column;gap:6px;">
                                <strong>{{ $item->title }}</strong>
                                @if($item->category)
                                    <span class="badge badge-neutral" style="align-self:flex-start;">{{ $item->category }}</span>
                                @endif
                                @if($item->caption)
                                    <p style="margin:0;font-size:0.84rem;color:var(--text-muted);">{{ $item->caption }}</p>
                                @endif
                                <div style="margin-top:auto;padding-top:8px;">
                                    <form method="POST" action="{{ route('admin.gallery.destroy', $item) }}" onsubmit="return confirm('Delete this gallery item?');">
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
