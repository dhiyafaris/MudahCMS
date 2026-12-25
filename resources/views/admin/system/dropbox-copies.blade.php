@extends('admin.layouts.app')

@section('title', __('cms.offsite.dropbox_copies'))

@section('content')
    <div class="page-header">
        <h1 class="page-title">{{ __('cms.offsite.dropbox_copies') }}</h1>
        <a href="{{ route('admin.system.index') }}#offsite" class="btn btn-secondary">{{ __('cms.common.back') }}</a>
    </div>

    @if($sites === [])
        <div class="card"><div class="card-body">{{ __('cms.offsite.dropbox_empty') }}</div></div>
    @elseif(count($sites) > 1)
        <div class="card">
            <div class="card-body">
                <form method="GET" action="{{ route('admin.system.dropbox.copies') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                    <div style="flex:1;min-width:200px;max-width:420px;">
                        <label class="form-label" for="site">{{ __('cms.offsite.dropbox_site') }}</label>
                        <select id="site" name="site" class="form-select">
                            @foreach($sites as $name)
                                <option value="{{ $name }}" @selected($name === $site)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-secondary">{{ __('cms.offsite.dropbox_show') }}</button>
                </form>
            </div>
        </div>
    @endif

    @if($copies !== null)
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('cms.offsite.dropbox_step_data') }}</h2></div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.offsite.dropbox_data_help') }}</p>
                @if($copies === [])
                    <p>{{ __('cms.offsite.none_sent') }}</p>
                @else
                    <ul style="list-style:none;margin:0;padding:0;">
                        @foreach($copies as $copy)
                            <li style="display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;border-top:1px solid var(--border);padding:12px 0;">
                                <div style="flex:1 1 220px;min-width:0;overflow-wrap:anywhere;">
                                    <strong>{{ \App\Support\Cms::localTimestamp($copy['time'])->format('d M Y, H:i') }}</strong>
                                    <br><span style="color:var(--text-muted);font-size:.9rem;">{{ $copy['name'] }} ({{ number_format($copy['size'] / 1048576, 2) }} MB)</span>
                                </div>
                                <form method="POST" action="{{ route('admin.system.dropbox.fetch') }}">
                                    @csrf
                                    <input type="hidden" name="site" value="{{ $site }}">
                                    <input type="hidden" name="name" value="{{ $copy['name'] }}">
                                    <button type="submit" class="btn btn-secondary btn-sm">{!! cms_icon('download', 14) !!} {{ __('cms.offsite.fetch') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('cms.offsite.dropbox_step_photos') }}</h2></div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.offsite.photos_help') }}</p>
                <button type="button" id="fetch-photos" class="btn btn-secondary" data-url="{{ route('admin.system.dropbox.photos') }}" data-site="{{ $site }}">{{ __('cms.offsite.fetch_photos') }}</button>
                <p id="fetch-photos-status" role="status" style="margin:12px 0 0;font-weight:600;"></p>
            </div>
        </div>
    @endif

    @php
        $texts = ['busy' => __('cms.offsite.photos_busy'), 'left' => __('cms.offsite.photos_left'), 'done' => __('cms.offsite.photos_done'), 'stuck' => __('cms.offsite.photos_stuck'), 'failed' => __('cms.offsite.dropbox_unreachable')];
    @endphp
    <script nonce="{{ cms_csp_nonce() }}">
        (function () {
            const button = document.getElementById('fetch-photos');
            if (!button) { return; }
            const status = document.getElementById('fetch-photos-status');
            const text = @json($texts);

            button.addEventListener('click', async () => {
                button.disabled = true;
                status.textContent = text.busy;
                let before = Infinity;
                let failures = 0;
                while (true) {
                    let data = {};
                    try {
                        const body = new FormData();
                        body.append('site', button.dataset.site);
                        const answer = await fetch(button.dataset.url, { method: 'POST', body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) } });
                        data = await answer.json();
                    } catch (e) { data = {}; }

                    if (typeof data.left !== 'number') {
                        // One dropped request is normal on a busy host. Photos that arrived stay.
                        if (!data.error && ++failures < 4) { await new Promise((r) => setTimeout(r, 3000)); continue; }
                        status.textContent = data.error || text.failed;
                        break;
                    }
                    failures = 0;
                    if (data.left === 0) { status.textContent = text.done.replace(':total', data.total); break; }
                    if (data.left >= before) { status.textContent = text.stuck.replace(':left', data.left); break; }
                    before = data.left;
                    status.textContent = text.left.replace(':left', data.left).replace(':total', data.total);
                }
                button.disabled = false;
            });
        })();
    </script>
@endsection
