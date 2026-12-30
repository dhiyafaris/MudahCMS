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
            <p style="margin:0 0 8px;">{{ __('cms.media.in_use') }}</p>
            <ul style="margin:0 0 12px;padding-left:20px;overflow-wrap:anywhere;">
                @foreach($inUse['photos'] as $photo)
                    <li><strong>{{ $photo['name'] }}</strong>: {{ implode(', ', $photo['places']) }}</li>
                @endforeach
            </ul>
            <div style="display:flex;flex-wrap:wrap;gap:10px;">
                @foreach(['others' => __('cms.media.delete_unused', ['count' => count($inUse['others'])]), 'all' => count($inUse['all']) > 1 ? __('cms.media.delete_all_anyway', ['count' => count($inUse['all'])]) : __('cms.media.delete_anyway')] as $which => $label)
                    @continue($inUse[$which] === [])
                    <form method="POST" action="{{ route('admin.media.destroy-selected') }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="page" value="{{ $media->currentPage() }}">
                        @foreach($inUse[$which] as $id)
                            <input type="hidden" name="ids[]" value="{{ $id }}">
                        @endforeach
                        @if($which === 'all')
                            <input type="hidden" name="confirm_in_use" value="1">
                        @endif
                        <button type="submit" class="btn {{ $which === 'all' ? 'btn-danger-outline' : 'btn-secondary' }} btn-sm">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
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
                        <label class="media-item-tick">
                            <input type="checkbox" name="ids[]" value="{{ $item->id }}" form="delete-selected" autocomplete="off" aria-label="{{ __('cms.media.select_one', ['name' => $item->original_name]) }}">
                        </label>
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
                                <input type="hidden" name="page" value="{{ $media->currentPage() }}">
                                <button type="submit" class="btn btn-danger-outline btn-sm">
                                    {{ __('cms.common.delete') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- After the grid, so it can stay at the bottom of the screen while scrolling. The ticks above belong to it. --}}
        <form id="delete-selected" class="media-select-bar" method="POST" action="{{ route('admin.media.destroy-selected') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="page" value="{{ $media->currentPage() }}">
            <label class="form-check">
                <input type="checkbox" id="select-page" autocomplete="off">
                <span>{{ __('cms.media.select_page') }}</span>
            </label>
            <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.media.delete_selected', ['count' => 0]) }}</button>
        </form>

        {{ $media->links() }}

        <script nonce="{{ cms_csp_nonce() }}">
            (function () {
                const form = document.getElementById('delete-selected');
                const all = document.getElementById('select-page');
                const button = form.querySelector('button');
                const ticks = [...document.querySelectorAll('.media-item-tick input')];
                const text = @json(['button' => __('cms.media.delete_selected'), 'confirm' => __('cms.media.confirm_selected')]);

                function update() {
                    const count = ticks.filter((tick) => tick.checked).length;
                    all.checked = count === ticks.length;
                    all.indeterminate = count > 0 && count < ticks.length;
                    button.disabled = count === 0;
                    button.textContent = text.button.replace(':count', count);
                    form.dataset.confirm = text.confirm.replace(':count', count);
                }

                all.addEventListener('change', () => { ticks.forEach((tick) => { tick.checked = all.checked; }); update(); });
                ticks.forEach((tick) => tick.addEventListener('change', update));
                // Back can show the page as it was left, ticks included. Otherwise autocomplete="off" keeps old ticks off new photos.
                window.addEventListener('pageshow', update);
                update();
            })();
        </script>
    @endif
@endsection
