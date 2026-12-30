<div class="card" id="offsite" data-jump="{{ __('cms.jump.offsite') }}">
    <div class="card-header">
        <h2 class="card-title">{!! cms_icon('shield', 16) !!} {{ __('cms.offsite.title') }}</h2>
    </div>
    <div class="card-body">
        <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.offsite.desc') }}</p>
        @error('offsite')
            <div class="alert alert-danger" role="alert">{{ $message }}</div>
        @enderror

        @foreach($offsite as $key => $backup)
            @php
                $state = $backup->state();
                $place = $backup->place->label();
            @endphp
            <section style="border-top:1px solid var(--border);padding:16px 0;">
                <h3 style="margin:0 0 8px;font-size:1rem;">
                    {{ $place }}
                    <span class="badge {{ $backup->isOnHere() ? 'badge-success' : 'badge-neutral' }}">{{ $backup->isOnHere() ? __('cms.status.active') : __('cms.status.inactive') }}</span>
                </h3>
                <p style="margin:0 0 12px;color:var(--text-muted);">{{ __('cms.offsite.about_'.$key) }}</p>

                @if($problem = $backup->problem())
                    <div class="alert alert-warning" role="status">{{ $problem }}</div>
                @endif

                @if($backup->isOnHere())
                    <p style="margin:0 0 12px;">
                        {{ $state['sent'] > 0
                            ? __('cms.offsite.last_sent', ['time' => \App\Support\Cms::localTimestamp($state['sent'])->format('d M Y, H:i')])
                            : __('cms.offsite.none_sent') }}
                        @if($key === 'dropbox' && ($photos = \App\Support\Backup\OffsitePhotos::state())['at'] > 0)
                            <br>{{ $photos['left'] > 0 ? __('cms.offsite.photos_going', $photos) : __('cms.offsite.photos_all', $photos) }}
                        @endif
                    </p>
                    <div style="display:flex;flex-wrap:wrap;gap:10px;">
                        <form method="POST" action="{{ route('admin.system.offsite.send', $key) }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">{!! cms_icon('send', 14) !!} {{ __('cms.offsite.send_now') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.system.offsite.off', $key) }}" data-confirm="{{ __('cms.offsite.confirm_off', ['place' => $place]) }}">
                            @csrf
                            <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.offsite.turn_off') }}</button>
                        </form>
                    </div>
                @elseif(! $backup->place->connected())
                    <p style="margin:0;">
                        {{ __('cms.offsite.connect_first', ['place' => $place]) }}
                        <a href="{{ $key === 'dropbox' ? route('admin.system.dropbox.connect') : route('admin.settings.edit').'#notifications-section' }}" style="font-weight:700;">{{ __('cms.offsite.connect_link', ['place' => $place]) }}</a>
                    </p>
                @else
                    <form method="POST" action="{{ route('admin.system.offsite.code') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                        @csrf
                        <input type="hidden" name="place" value="{{ $key }}">
                        <div style="flex:1;min-width:200px;max-width:320px;">
                            <label class="form-label" for="offsite_pw_{{ $key }}">{{ __('cms.security.confirm_password_label') }}</label>
                            <input id="offsite_pw_{{ $key }}" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary">{{ __('cms.offsite.turn_on', ['place' => $place]) }}</button>
                    </form>
                @endif

                @if($key === 'dropbox' && $backup->place->connected())
                    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:12px;">
                        <a href="{{ route('admin.system.dropbox.copies') }}" class="btn btn-secondary btn-sm">{!! cms_icon('download', 14) !!} {{ __('cms.offsite.dropbox_get_back') }}</a>
                        <form method="POST" action="{{ route('admin.system.dropbox.disconnect') }}" data-confirm="{{ __('cms.offsite.dropbox_confirm_off') }}">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.offsite.dropbox_disconnect') }}</button>
                        </form>
                    </div>
                @endif
            </section>
        @endforeach

        @if($offsiteHasCode)
            <details style="border-top:1px solid var(--border);padding-top:16px;">
                <summary style="cursor:pointer;font-weight:700;">{{ __('cms.offsite.code_title') }}</summary>
                <p style="color:var(--text-muted);">{{ __('cms.offsite.code_view_desc') }}</p>
                <form method="POST" action="{{ route('admin.system.offsite.code') }}" style="display:grid;gap:12px;max-width:420px;">
                    @csrf
                    <div>
                        <label class="form-label" for="offsite_code_pw">{{ __('cms.security.confirm_password_label') }}</label>
                        <input id="offsite_code_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                    </div>
                    <input type="hidden" name="code_version" value="{{ \App\Support\Backup\OffsiteBackup::codeVersion() }}">
                    <label class="form-check" style="margin:0;">
                        <input type="checkbox" name="new_code" value="1">
                        <span>{{ __('cms.offsite.new_code') }}</span>
                    </label>
                    <button type="submit" class="btn btn-secondary" style="justify-self:start;">{{ __('cms.offsite.show_code') }}</button>
                </form>
            </details>
        @endif
    </div>
</div>
