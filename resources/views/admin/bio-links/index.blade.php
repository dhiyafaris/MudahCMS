@extends('admin.layouts.app')

@section('title', __('cms.bio_links.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.bio_links.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.bio_links.subtitle') }}</p>
        </div>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary">
            {{ __('cms.nav.view_website') }} &#8599;
        </a>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.bio_links.add_heading') }}</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.bio-links.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="title">{{ __('cms.bio_links.field_title') }}</label>
                        <input id="title" type="text" name="title" value="{{ $editingId ? '' : old('title') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => __('cms.bio_links.title_example')]) }}" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="url">{{ __('cms.bio_links.field_url') }}</label>
                        <input id="url" type="text" name="url" value="{{ $editingId ? '' : old('url') }}" class="form-control" placeholder="https://wa.me/60123456789" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="subtitle">{{ __('cms.bio_links.field_subtitle') }}</label>
                        <input id="subtitle" type="text" name="subtitle" value="{{ $editingId ? '' : old('subtitle') }}" class="form-control" placeholder="{{ __('cms.bio_links.subtitle_example') }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="icon">{{ __('cms.bio_links.field_icon') }}</label>
                        <input id="icon" type="text" name="icon" value="{{ $editingId ? '' : old('icon') }}" class="form-control" placeholder="message, globe, bag, link" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="button_style">{{ __('cms.bio_links.field_style') }}</label>
                        <select id="button_style" name="button_style" class="form-select">
                            <option value="default">{{ __('cms.bio_links.style_default') }}</option>
                            <option value="highlight">{{ __('cms.bio_links.style_highlight') }}</option>
                            <option value="outline">{{ __('cms.bio_links.style_outline') }}</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="sort_order">{{ __('cms.bio_links.field_order') }}</label>
                        <input id="sort_order" type="number" name="sort_order" value="{{ $editingId ? $links->count() + 1 : old('sort_order', $links->count() + 1) }}" class="form-control" min="0">
                    </div>
                </div>
                <input type="hidden" name="is_active" value="1">
                <button type="submit" class="btn btn-primary">{{ __('cms.common.create') }}</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.bio_links.title') }} ({{ $links->count() }})</h2>
        </div>
        @if($links->isEmpty())
            <div class="card-body">
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.bio_links.empty') }}</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('cms.bio_links.field_title') }}</th>
                            <th>{{ __('cms.bio_links.field_url') }}</th>
                            <th>{{ __('cms.bio_links.clicks') }}</th>
                            <th>{{ __('cms.common.status') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($links as $link)
                            @php($isEditing = $editingId === $link->id)
                            <tr>
                                <td>{{ $link->sort_order }}</td>
                                <td>
                                    <strong>{{ $link->icon }} {{ $link->title }}</strong>
                                    @if($link->subtitle)
                                        <div style="font-size:0.84rem;color:var(--text-muted);">{{ $link->subtitle }}</div>
                                    @endif
                                    <details style="margin-top:6px;" @if($isEditing) open @endif>
                                        <summary style="cursor:pointer;font-size:13px;font-weight:700;color:var(--primary);">{{ __('cms.common.edit') }}</summary>
                                        <form method="POST" action="{{ route('admin.bio-links.update', $link) }}" style="margin-top:10px;display:grid;gap:8px;min-width:220px;">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="editing" value="{{ $link->id }}">
                                            <input type="text" name="title" value="{{ $isEditing ? old('title') : $link->title }}" class="form-control" maxlength="140" required aria-label="{{ __('cms.bio_links.field_title') }}" placeholder="{{ __('cms.bio_links.field_title') }}">
                                            <input type="text" name="url" value="{{ $isEditing ? old('url') : $link->url }}" class="form-control" maxlength="500" required aria-label="{{ __('cms.bio_links.field_url') }}" placeholder="{{ __('cms.bio_links.field_url') }}">
                                            <input type="text" name="subtitle" value="{{ $isEditing ? old('subtitle') : $link->subtitle }}" class="form-control" maxlength="180" aria-label="{{ __('cms.bio_links.field_subtitle') }}" placeholder="{{ __('cms.bio_links.field_subtitle') }}">
                                            <input type="text" name="icon" value="{{ $isEditing ? old('icon') : $link->icon }}" class="form-control" maxlength="20" aria-label="{{ __('cms.bio_links.field_icon') }}" placeholder="{{ __('cms.bio_links.field_icon') }}">
                                            <select name="button_style" class="form-select" aria-label="{{ __('cms.bio_links.field_style') }}">
                                                @foreach(['default', 'highlight', 'outline'] as $style)
                                                    <option value="{{ $style }}" @selected(($isEditing ? old('button_style') : $link->button_style) === $style)>{{ __('cms.bio_links.style_'.$style) }}</option>
                                                @endforeach
                                            </select>
                                            <input type="number" name="sort_order" value="{{ $isEditing ? old('sort_order') : $link->sort_order }}" class="form-control" min="0" max="9999" aria-label="{{ __('cms.bio_links.field_order') }}">
                                            <label class="form-check" style="margin:0;font-size:13px;">
                                                <input type="checkbox" name="is_active" value="1" @checked($isEditing ? old('is_active') : $link->is_active)>
                                                <span>{{ __('cms.status.active') }}</span>
                                            </label>
                                            <button type="submit" class="btn btn-primary btn-sm">{{ __('cms.common.save') }}</button>
                                        </form>
                                    </details>
                                </td>
                                <td style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                    <a href="{{ \App\Support\Cms::siteHref($link->url) }}" target="_blank" rel="noopener">{{ $link->url }}</a>
                                </td>
                                <td><span class="badge badge-neutral">{{ number_format($link->click_count) }}</span></td>
                                <td>
                                    <span class="badge {{ $link->is_active ? 'badge-success' : 'badge-neutral' }}">
                                        {{ $link->is_active ? __('cms.status.active') : __('cms.status.inactive') }}
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <form method="POST" action="{{ route('admin.bio-links.toggle', $link) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-secondary btn-sm">
                                                {{ $link->is_active ? __('cms.studio.disable') : __('cms.studio.enable') }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.bio-links.destroy', $link) }}" data-confirm="{{ __('cms.bio_links.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.common.delete') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
