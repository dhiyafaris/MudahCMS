@extends('admin.layouts.app')

@section('title', __('cms.media.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.media.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.media.subtitle') }}</p>
        </div>
    </div>

    @if($inUse = session('media_in_use'))
        <div class="alert alert-warning" role="alert">
            <p style="margin:0 0 8px;">{{ __('cms.media.in_use', ['name' => $inUse['name']]) }}</p>
            <ul style="margin:0 0 12px;padding-left:20px;">
                @foreach($inUse['places'] as $place)
                    <li>{{ $place }}</li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('admin.media.destroy', $inUse['id']) }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="confirm_in_use" value="1">
                <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.media.delete_anyway') }}</button>
            </form>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">{{ __('cms.media.upload_heading') }}</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="files">{{ __('cms.media.select_files') }}</label>
                    <input
                        id="files"
                        type="file"
                        name="files[]"
                        class="form-control"
                        multiple
                        required
                        accept="image/jpeg,image/png,image/webp,image/gif"
                    >
                    <span class="form-help">{{ __('cms.media.upload_help') }}</span>
                </div>
                <button type="submit" class="btn btn-primary">{{ __('cms.media.upload_btn') }}</button>
            </form>
        </div>
    </div>

    @if($media->isEmpty())
        <div class="card">
            <div class="card-body">
                <p style="margin:0;color:var(--text-muted);">{{ __('cms.media.empty') }}</p>
            </div>
        </div>
    @else
        <div class="media-library-grid">
            @foreach($media as $item)
                <div class="media-item-card">
                    <div class="media-item-thumb">
                        <a href="{{ $item->url() }}" target="_blank" rel="noopener">
                            <img src="{{ $item->relativeUrl() }}" alt="{{ $item->alt_text }}">
                        </a>
                    </div>
                    <div class="media-item-body">
                        <div class="media-item-title">{{ $item->original_name }}</div>
                        <div class="media-item-meta">
                            {{ $item->humanSize() }}
                            @if($item->width && $item->height)
                                &middot; {{ $item->width }}&times;{{ $item->height }}
                            @endif
                        </div>

                        @unless($item->hasRealAltText())
                            <span class="badge badge-warning" style="align-self:flex-start;margin-bottom:6px;">{{ __('cms.media.alt_missing') }}</span>
                        @endunless
                        <form method="POST" action="{{ route('admin.media.update', $item) }}">
                            @csrf
                            @method('PATCH')
                            <input
                                type="text"
                                name="alt_text"
                                value="{{ $item->hasRealAltText() ? $item->alt_text : '' }}"
                                maxlength="255"
                                class="form-control"
                                style="padding:7px 10px;font-size:14px;margin-bottom:6px;"
                                placeholder="{{ __('cms.media.alt_label') }}"
                            >
                            <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;">
                                {{ __('cms.common.update') }}
                            </button>
                        </form>

                        <div class="btn-group" style="margin-top:auto;">
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                style="flex:1;"
                                data-copy-url="{{ $item->relativeUrl() }}"
                                data-copied-text="{{ __('cms.common.copied') }}"
                            >
                                {{ __('cms.common.copy_url') }}
                            </button>
                            <form method="POST" action="{{ route('admin.media.destroy', $item) }}" data-confirm="{{ __('cms.common.confirm_delete') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger-outline btn-sm">
                                    {{ __('cms.common.delete') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{ $media->links() }}
    @endif
@endsection
