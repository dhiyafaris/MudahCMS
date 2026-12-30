@extends('admin.layouts.app')

@section('title', __('cms.offsite.dropbox_get_back'))

@section('content')
    <div class="page-header">
        <h1 class="page-title">{{ __('cms.offsite.dropbox_get_back') }}</h1>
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
            <div class="card-body">
                @if($copies === [])
                    <p style="margin:0;">{{ __('cms.offsite.none_sent') }}</p>
                @else
                    {{-- The script first downloads and checks the copy, then the photos, and then posts this form. --}}
                    <form id="dropbox-restore" method="POST" action="{{ route('admin.system.backups.restore') }}" data-check="{{ route('admin.system.dropbox.fetch') }}" data-confirm="{{ __('cms.system.restore_confirm') }}" style="display:grid;gap:16px;max-width:520px;">
                        @csrf
                        <input type="hidden" name="site" value="{{ $site }}">
                        <p style="margin:0;color:var(--text-muted);">{{ __('cms.offsite.dropbox_restore_help') }}</p>
                        <div>
                            <label class="form-label" for="copy">{{ __('cms.offsite.dropbox_which') }}</label>
                            <select id="copy" name="saved_backup" class="form-select">
                                @foreach($copies as $copy)
                                    <option value="{{ $copy['name'] }}">{{ \App\Support\Cms::localTimestamp($copy['time'])->format('d M Y, H:i') }}{{ $loop->first ? ' ('.__('cms.offsite.dropbox_latest').')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="recovery_code">{{ __('cms.offsite.dropbox_code') }}</label>
                            <input id="recovery_code" type="text" name="recovery_code" class="form-control" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="100" aria-describedby="recovery-code-help" required>
                            <span id="recovery-code-help" class="form-help">{{ __('cms.offsite.dropbox_code_help') }}</span>
                        </div>
                        <div>
                            <label class="form-label" for="restore_pw">{{ __('cms.security.confirm_password_label') }}</label>
                            <input id="restore_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                        </div>
                        <label class="form-check" style="margin:0;">
                            <input type="checkbox" id="with-photos" checked>
                            <span>{{ __('cms.offsite.dropbox_with_photos') }}</span>
                        </label>
                        <button type="submit" class="btn btn-primary" style="justify-self:start;">{{ __('cms.offsite.dropbox_restore') }}</button>
                    </form>
                @endif
                <p id="dropbox-status" role="status" style="margin:12px 0 0;font-weight:600;overflow-wrap:anywhere;"></p>

                <details style="border-top:1px solid var(--border);margin-top:16px;padding-top:16px;">
                    <summary style="cursor:pointer;font-weight:700;">{{ __('cms.offsite.dropbox_photos_only') }}</summary>
                    <p style="color:var(--text-muted);">{{ __('cms.offsite.photos_help') }}</p>
                    <button type="button" id="fetch-photos" class="btn btn-secondary">{{ __('cms.offsite.fetch_photos') }}</button>
                </details>
            </div>
        </div>

        @php
            $texts = [
                'checking' => __('cms.offsite.dropbox_checking'), 'restoring' => __('cms.offsite.dropbox_restoring'), 'photosFailed' => __('cms.offsite.dropbox_photos_failed'),
                'busy' => __('cms.offsite.photos_busy'), 'left' => __('cms.offsite.photos_left'), 'done' => __('cms.offsite.photos_done'), 'stuck' => __('cms.offsite.photos_stuck'), 'failed' => __('cms.offsite.dropbox_unreachable'),
            ];
        @endphp
        <script nonce="{{ cms_csp_nonce() }}">
            (function () {
                const form = document.getElementById('dropbox-restore');
                const photosButton = document.getElementById('fetch-photos');
                const status = document.getElementById('dropbox-status');
                const text = @json($texts);
                const buttons = [photosButton, form?.querySelector('button')].filter(Boolean);
                // Inert keeps the fields as they were checked, and unlike disabled ones they are still sent.
                const busy = (on) => { buttons.forEach((button) => { button.disabled = on; }); if (form) { form.inert = on; } };

                async function post(url, body) {
                    try {
                        const answer = await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) } });
                        const data = await answer.json();
                        return answer.ok ? data : { error: data.error || data.message || text.failed };
                    } catch (e) { return {}; }
                }

                // Asks for some photos at a time until none are left. Returns the total, or throws a message.
                async function bringPhotos() {
                    status.textContent = text.busy;
                    let before = Infinity;
                    let failures = 0;
                    while (true) {
                        const body = new FormData();
                        body.append('site', @json($site));
                        const data = await post(@json(route('admin.system.dropbox.photos')), body);
                        if (typeof data.left !== 'number') {
                            // One dropped request is normal on a busy host. Photos that arrived stay.
                            if (!data.error && ++failures < 4) { await new Promise((r) => setTimeout(r, 3000)); continue; }
                            throw new Error(data.error || text.failed);
                        }
                        failures = 0;
                        if (data.left === 0) { return data.total; }
                        if (data.left >= before) { throw new Error(text.stuck.replace(':left', data.left)); }
                        before = data.left;
                        status.textContent = text.left.replace(':left', data.left).replace(':total', data.total);
                    }
                }

                photosButton.addEventListener('click', async () => {
                    busy(true);
                    try { status.textContent = text.done.replace(':total', await bringPhotos()); } catch (e) { status.textContent = e.message; }
                    busy(false);
                });

                form?.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    busy(true);
                    status.textContent = text.checking;
                    const checked = await post(form.dataset.check, new FormData(form));
                    if (!checked.ok) {
                        status.textContent = checked.error || text.failed;
                        busy(false);
                        return;
                    }
                    if (document.getElementById('with-photos').checked) {
                        try { await bringPhotos(); } catch (e) {
                            status.textContent = e.message + ' ' + text.photosFailed;
                            busy(false);
                            return;
                        }
                    }
                    status.textContent = text.restoring;
                    // The copy is one of the saved backups now, so the normal restore takes over.
                    form.submit();
                });
            })();
        </script>
    @endif
@endsection
