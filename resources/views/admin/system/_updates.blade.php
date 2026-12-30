@php
    $state = $update['state'];
    $status = $state['status'] ?? 'idle';
    $recentlyFinished = isset($state['finished_at']) && time() - (int) $state['finished_at'] < 1800;
@endphp
<div class="card" id="updates" data-jump="{{ __('cms.jump.updates') }}">
    <div class="card-header">
        <h2 class="card-title">{!! cms_icon('refresh', 16) !!} {{ __('cms.update.title') }}</h2>
        <form method="POST" action="{{ route('admin.system.update.check') }}">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.update.check_btn') }}</button>
        </form>
    </div>
    <div class="card-body">
        <p style="margin-top:0;">
            {{ __('cms.update.current', ['version' => $update['current']]) }}
            @if($update['available'])
                <strong>{{ __('cms.update.available', ['version' => $update['available']['version']]) }}</strong>
                <a href="{{ $update['available']['notes_url'] }}" target="_blank" rel="noopener">{{ __('cms.update.notes_link') }}</a>
            @elseif(isset($update['latest']['version']))
                {{ __('cms.update.up_to_date') }}
            @endif
        </p>
        @if(isset($update['latest']['error']))
            <p style="color:var(--text-muted);">{{ __('cms.update.check_error', ['error' => $update['latest']['error']]) }}</p>
        @endif
        @if(isset($update['latest']['checked_at']))
            <p style="color:var(--text-muted);font-size:13px;">{{ __('cms.update.checked_at', ['time' => \Illuminate\Support\Carbon::createFromTimestamp($update['latest']['checked_at'])->diffForHumans()]) }}</p>
        @endif

        @if($update['restorePending'] && $status === 'done')
            <div class="alert alert-danger" role="alert">{{ __('cms.update.undo_unfinished', ['version' => $state['from'] ?? '']) }} {{ $state['error'] ?? '' }}</div>
        @elseif($status === 'done' && $recentlyFinished)
            <div class="alert alert-success" role="status">{{ __('cms.update.done', ['version' => $state['to'] ?? '']) }}</div>
        @elseif($update['restorePending'])
            <div class="alert alert-danger" role="alert">{{ __('cms.update.retry_needed', ['version' => $state['to'] ?? '', 'error' => $state['error'] ?? '']) }}</div>
        @elseif($status === 'failed' && $recentlyFinished)
            <div class="alert alert-danger" role="alert">{{ __('cms.update.last_failed', ['version' => $state['to'] ?? '', 'error' => $state['error'] ?? '']) }}</div>
        @endif

        <div id="update-progress" @unless($update['busy']) hidden @endunless style="margin:12px 0;">
            <strong>{{ __('cms.update.running_title') }}</strong>
            <div style="height:10px;background:var(--border);border-radius:6px;overflow:hidden;margin:8px 0;">
                <div id="update-bar" style="height:100%;width:0;background:var(--primary);transition:width .3s;"></div>
            </div>
            <p id="update-message" style="margin:0;color:var(--text-muted);" aria-live="polite"></p>
            @if($update['busy'])
                <button type="button" class="btn btn-primary" id="update-resume" style="margin-top:10px;">{{ __('cms.update.resume_btn') }}</button>
            @endif
        </div>

        @unless($update['busy'])
            @php($canUpdate = $update['available'] && ! $update['problems'])
            @if($update['problems'])
                <div style="padding:14px;border:1px solid var(--border);border-radius:8px;">
                    <strong>{{ __('cms.update.manual_title') }}</strong>
                    <p style="margin:6px 0;">{{ __('cms.update.manual_desc', ['reasons' => implode(' ', $update['problems'])]) }}</p>
                    <a href="{{ rtrim((string) config('cms.github_url'), '/') }}/blob/main/docs/CPANEL-INSTALL.md#{{ app()->getLocale() === 'ms' ? 'naik-taraf' : 'upgrading' }}" target="_blank" rel="noopener">{{ __('cms.update.manual_link') }}</a>
                </div>
            @else
                <p style="color:var(--success);font-weight:600;">{!! cms_icon('shield', 14) !!} {{ __('cms.update.host_ready') }}</p>
            @endif

            {{-- The full backup is always offered: worth having before any big change, not only updates. --}}
            <div id="update-steps">
                <h3 style="font-size:15px;margin:16px 0 6px;">{{ __($canUpdate ? 'cms.update.step1_title' : 'cms.update.backup_title') }}</h3>
                <p style="margin:0 0 8px;color:var(--text-muted);">{{ __($canUpdate ? 'cms.update.step1_desc' : 'cms.update.backup_desc') }} <strong>{{ __('cms.update.backup_private') }}</strong></p>
                @if($update['backupFresh'])
                    <p style="color:var(--success);font-weight:600;">{!! cms_icon('shield', 14) !!} {{ __($canUpdate ? 'cms.update.backup_done' : 'cms.update.backup_done_plain', ['time' => \App\Support\Cms::localTimestamp((int) $state['backup_at'])->format('H:i')]) }}</p>
                @else
                    <form id="full-backup-form" method="POST" action="{{ route('admin.system.update.full-backup') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                        @csrf
                        <input type="hidden" name="download_token" value="">
                        <div style="flex:1;min-width:200px;max-width:320px;">
                            <label class="form-label" for="full_backup_pw">{{ __('cms.security.confirm_password_label') }}</label>
                            <input id="full_backup_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary" id="full-backup-btn">{!! cms_icon('download', 15) !!} {{ __('cms.update.full_backup_btn') }}</button>
                        <p id="full-backup-wait" class="form-help" style="flex-basis:100%;margin:6px 0 0;" aria-live="polite" hidden>{{ __('cms.update.backup_preparing') }}</p>
                    </form>
                @endif

                @if($canUpdate)
                    <h3 style="font-size:15px;margin:20px 0 6px;">{{ __('cms.update.step2_title') }}</h3>
                    <p style="margin:0 0 8px;color:var(--text-muted);">{{ __('cms.update.step2_desc') }}</p>
                    <form id="update-start-form" method="POST" action="{{ route('admin.system.update.start') }}" data-confirm-text="{{ __('cms.update.update_confirm') }}">
                        @csrf
                        <fieldset @unless($update['backupFresh']) disabled @endunless style="border:0;padding:0;margin:0;">
                            <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:10px;">
                                <input type="checkbox" name="backup_saved" value="1" required style="margin-top:3px;width:18px;height:18px;">
                                <span>{{ __('cms.update.tick_label') }}</span>
                            </label>
                            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                                <div style="flex:1;min-width:200px;max-width:320px;">
                                    <label class="form-label" for="update_pw">{{ __('cms.security.confirm_password_label') }}</label>
                                    <input id="update_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                                </div>
                                <button type="submit" class="btn btn-primary">{!! cms_icon('refresh', 15) !!} {{ __('cms.update.update_btn', ['version' => $update['available']['version']]) }}</button>
                            </div>
                        </fieldset>
                    </form>
                    <p id="update-error" class="alert alert-danger" role="alert" hidden style="margin-top:12px;"></p>
                @endif
            </div>
        @endunless

        @if($update['canUndo'] && ! $update['busy'])
            @php($undoText = $update['restorePending'] ? 'retry' : 'undo')
            <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--border);">
                <strong>{{ __("cms.update.{$undoText}_title") }}</strong>
                <p style="margin:4px 0 10px;color:var(--text-muted);">{{ __("cms.update.{$undoText}_desc", ['from' => $state['from'] ?? '', 'to' => $state['to'] ?? '']) }}</p>
                <form method="POST" action="{{ route('admin.system.update.undo') }}" data-confirm="{{ __("cms.update.{$undoText}_confirm") }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                    @csrf
                    <div style="flex:1;min-width:200px;max-width:320px;">
                        <label class="form-label" for="undo_pw">{{ __('cms.security.confirm_password_label') }}</label>
                        <input id="undo_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-secondary">{!! cms_icon('history', 15) !!} {{ __("cms.update.{$undoText}_btn") }}</button>
                </form>
            </div>
        @endif
    </div>
</div>

<script nonce="{{ cms_csp_nonce() }}">
(function () {
    // A file download doesn't reload the page, so the Update step would stay locked until a manual
    // reload. The server sets a short cookie carrying this token when the backup starts downloading;
    // seeing it, the page reloads itself and shows the unlocked step.
    const backupForm = document.getElementById('full-backup-form');
    if (backupForm) {
        backupForm.addEventListener('submit', () => {
            const ticket = Math.random().toString(36).slice(2) + Date.now().toString(36);
            backupForm.querySelector('[name="download_token"]').value = ticket;
            document.getElementById('full-backup-wait').hidden = false;
            const started = Date.now();
            const timer = setInterval(() => {
                if (document.cookie.split('; ').includes('mc_backup_ready=' + ticket)) {
                    clearInterval(timer);
                    setTimeout(() => window.location.reload(), 1500);
                } else if (Date.now() - started > 15 * 60 * 1000) {
                    clearInterval(timer);
                }
            }, 1000);
        });
    }

    const box = document.getElementById('update-progress');
    const bar = document.getElementById('update-bar');
    const msg = document.getElementById('update-message');
    const form = document.getElementById('update-start-form');
    const errorBox = document.getElementById('update-error');
    const stepUrl = @json(route('admin.system.update.step'));
    const token = @json(csrf_token());

    function show(data) {
        box.hidden = false;
        bar.style.width = (data.percent || 0) + '%';
        msg.textContent = data.message || '';
    }

    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: body || new FormData(),
            credentials: 'same-origin',
        });
        let data = {};
        try { data = await res.json(); } catch (e) { data = {}; }
        if (!res.ok && !data.status) {
            throw new Error(data.error || data.message || ('HTTP ' + res.status));
        }
        return data;
    }

    async function run(data) {
        let retries = 0;
        show(data);
        while (data.status && !['done', 'failed'].includes(data.status)) {
            // A short pause: when another step is still running, the server only reports progress.
            await new Promise(r => setTimeout(r, 400));
            try {
                data = await post(stepUrl);
                retries = 0;
                show(data);
            } catch (e) {
                // A busy server can drop one request; the step is safe to ask for again.
                if (++retries > 4) { msg.textContent = e.message; return; }
                await new Promise(r => setTimeout(r, 2500));
            }
        }
        setTimeout(() => { window.location.hash = 'updates'; window.location.reload(); }, data.status === 'done' ? 1500 : 4000);
    }

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!window.confirm(form.dataset.confirmText)) { return; }
            errorBox.hidden = true;
            // Read the fields before disabling them: disabled fields are not sent.
            const body = new FormData(form);
            const fields = form.querySelector('fieldset');
            fields.disabled = true;
            try {
                const data = await post(form.action, body);
                document.getElementById('update-steps').hidden = true;
                run(data);
            } catch (err) {
                fields.disabled = false;
                errorBox.textContent = err.message;
                errorBox.hidden = false;
            }
        });
    }

    const resume = document.getElementById('update-resume');
    if (resume) {
        resume.addEventListener('click', () => { resume.hidden = true; run({ status: 'resume', percent: 0 }); });
    }
})();
</script>
