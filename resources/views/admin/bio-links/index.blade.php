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
                        <input id="title" type="text" name="title" value="{{ old('title') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => __('cms.bio_links.title_example')]) }}" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="url">{{ __('cms.bio_links.field_url') }}</label>
                        <input id="url" type="text" name="url" value="{{ old('url') }}" class="form-control" placeholder="https://wa.me/60123456789" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="subtitle">{{ __('cms.bio_links.field_subtitle') }}</label>
                        <input id="subtitle" type="text" name="subtitle" value="{{ old('subtitle') }}" class="form-control" placeholder="{{ __('cms.bio_links.subtitle_example') }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="icon">{{ __('cms.bio_links.field_icon') }}</label>
                        <input id="icon" type="text" name="icon" value="{{ old('icon') }}" class="form-control" placeholder="message, globe, bag, link" maxlength="20">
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
                        <input id="sort_order" type="number" name="sort_order" value="{{ old('sort_order', $links->count() + 1) }}" class="form-control" min="0">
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
                            <tr>
                                <td>{{ $link->sort_order }}</td>
                                <td>
                                    <strong>{{ $link->icon }} {{ $link->title }}</strong>
                                    @if($link->subtitle)
                                        <div style="font-size:0.84rem;color:var(--text-muted);">{{ $link->subtitle }}</div>
                                    @endif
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
