@extends('admin.layouts.app')

@section('title', __('cms.profile.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.profile.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.profile.subtitle') }}</p>
        </div>
    </div>

    <div class="card" style="max-width:740px;">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.profile.update') }}" data-save-bar>
                @csrf
                @method('PUT')

                <div class="form-group">
                    <label class="form-label" for="name">{{ __('cms.users.name') }}</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">{{ __('cms.users.email') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="form-control" required>
                </div>

                <hr style="border:none;border-top:1px solid var(--border-soft);margin:24px 0;">

                <div class="form-group">
                    <label class="form-label" for="current_password">{{ __('cms.profile.current_password') }}</label>
                    <input id="current_password" type="password" name="current_password" class="form-control" autocomplete="current-password">
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="password">{{ __('cms.profile.new_password') }}</label>
                        <input id="password" type="password" name="password" class="form-control" autocomplete="new-password">
                        @if($hasAiTokens)
                            <span class="form-help">{{ __('cms.security.ai_tokens_will_end') }}</span>
                        @endif
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password_confirmation">{{ __('cms.users.password_confirm') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
            </form>
        </div>
    </div>

    {{-- 2-Factor Authentication (2FA) Card --}}
    <div class="card" id="security-2fa" style="max-width:740px;">
        <div class="card-header">
            <h2 class="card-title">{!! cms_icon('shield', 17) !!} {{ __('cms.security.2fa_title') }}</h2>
            @if($user->hasTwoFactorEnabled())
                <span class="badge badge-success">{{ __('cms.security.2fa_status_on') }} ({{ strtoupper($user->two_factor_method) }})</span>
            @else
                <span class="badge badge-warning">{{ __('cms.security.2fa_status_off') }}</span>
            @endif
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.security.2fa_desc') }}</p>

            @if(session('two_factor_recovery_codes'))
                @php
                    $freshCodes = (array) session('two_factor_recovery_codes');
                @endphp
                <div style="border:2px solid #f59e0b;background:#fffbeb;border-radius:12px;padding:16px;margin-bottom:18px;">
                    <strong style="color:#92400e;">{!! cms_icon('key', 15) !!} {{ __('cms.security.recovery_codes_title') }}</strong>
                    <p style="margin:6px 0 12px;font-size:0.88rem;color:#78350f;">{{ __('cms.security.recovery_codes_warning') }}</p>
                    <div id="mudah-recovery-codes" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;font-family:monospace;font-size:0.95rem;font-weight:700;margin-bottom:12px;">
                        @foreach($freshCodes as $rc)
                            <div style="background:#fff;border:1px solid #fde68a;border-radius:8px;padding:8px;text-align:center;">{{ $rc }}</div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" data-copy="{{ implode("\n", $freshCodes) }}" data-copied-label="{{ __('cms.common.copied') }}">
                        {!! cms_icon('copy', 14) !!} {{ __('cms.security.copy_recovery_codes') }}
                    </button>
                </div>
            @endif

            @if(! $hasTwoFactorSchema)
                <div class="alert alert-danger">{{ __('cms.security.migrations_required') }}</div>
            @elseif($user->hasTwoFactorEnabled())
                <p style="font-size:0.92rem;margin-bottom:16px;">
                    <strong>{{ __('cms.security.active_method') }}:</strong> {{ strtoupper((string) $user->two_factor_method) }}
                    &middot;
                    <strong>{{ __('cms.security.recovery_remaining') }}:</strong> {{ $remainingRecoveryCodes }}
                </p>

                <div class="form-grid">
                    <form method="POST" action="{{ route('admin.2fa.recovery.regenerate') }}" style="border:1px solid var(--border);border-radius:10px;padding:14px;">
                        @csrf
                        <label class="form-label" for="regen_pw">{{ __('cms.security.regenerate_recovery_title') }}</label>
                        <input id="regen_pw" type="password" name="current_password" class="form-control" placeholder="{{ __('cms.security.confirm_password_label') }}" required style="margin-bottom:10px;">
                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.security.regenerate_recovery_btn') }}</button>
                    </form>

                    <form method="POST" action="{{ route('admin.2fa.disable') }}" style="border:1px solid #fecaca;background:#fef2f2;border-radius:10px;padding:14px;">
                        @csrf
                        <label class="form-label" for="disable_pw" style="color:#991b1b;">{{ __('cms.security.disable_2fa_title') }}</label>
                        <input id="disable_pw" type="password" name="current_password" class="form-control" placeholder="{{ __('cms.security.confirm_password_label') }}" required style="margin-bottom:10px;">
                        <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.security.disable_2fa_btn') }}</button>
                    </form>
                </div>
            @elseif($pendingTotpSecret !== '')
                <div style="border:1px solid var(--border);border-radius:12px;padding:18px;background:#f8fafc;">
                    <h3 style="margin:0 0 8px;font-size:1.02rem;">{{ __('cms.security.totp_step_title') }}</h3>
                    <p style="margin:0 0 14px;font-size:0.9rem;color:var(--text-muted);">{{ __('cms.security.totp_step_desc') }}</p>

                    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:center;margin-bottom:16px;">
                        <div style="background:#fff;padding:10px;border:1px solid var(--border);border-radius:10px;display:inline-block;">
                            {!! $pendingTotpQrSvg !!}
                        </div>
                        <div style="flex:1;min-width:220px;">
                            <div class="form-label">{{ __('cms.security.manual_secret_key') }}</div>
                            <code style="display:block;padding:10px 12px;background:#fff;border:1px solid var(--border);border-radius:8px;font-size:0.95rem;word-break:break-all;margin-bottom:10px;">{{ $pendingTotpSecret }}</code>
                            <button type="button" class="btn btn-secondary btn-sm" data-copy="{{ $pendingTotpSecret }}" data-copied-label="{{ __('cms.common.copied') }}">
                                {!! cms_icon('copy', 14) !!} {{ __('cms.security.copy_key') }}
                            </button>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.2fa.totp.confirm') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                        @csrf
                        <div style="flex:1;min-width:200px;">
                            <label class="form-label" for="totp_confirm_code">{{ __('cms.security.enter_6_digit') }}</label>
                            <input id="totp_confirm_code" type="text" name="code" class="form-control" inputmode="numeric" placeholder="123456" required style="font-family:monospace;letter-spacing:0.15em;">
                        </div>
                        <button type="submit" class="btn btn-primary">{{ __('cms.security.confirm_enable_btn') }}</button>
                        <button type="submit" form="cancel-2fa-setup-form" class="btn btn-secondary">{{ __('cms.common.cancel') }}</button>
                    </form>
                </div>
                <form id="cancel-2fa-setup-form" method="POST" action="{{ route('admin.2fa.cancel') }}" style="display:none;">@csrf</form>
            @elseif($pendingOtpChannel !== '')
                <div style="border:1px solid var(--border);border-radius:12px;padding:18px;background:#f8fafc;">
                    <h3 style="margin:0 0 8px;font-size:1.02rem;">{{ __('cms.security.otp_confirm_title', ['channel' => strtoupper($pendingOtpChannel)]) }}</h3>
                    <form method="POST" action="{{ route('admin.2fa.otp.confirm') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                        @csrf
                        <div style="flex:1;min-width:200px;">
                            <label class="form-label" for="otp_confirm_code">{{ __('cms.security.enter_6_digit') }}</label>
                            <input id="otp_confirm_code" type="text" name="code" class="form-control" inputmode="numeric" placeholder="123456" required style="font-family:monospace;letter-spacing:0.15em;">
                        </div>
                        <button type="submit" class="btn btn-primary">{{ __('cms.security.confirm_enable_btn') }}</button>
                        <button type="submit" form="cancel-2fa-setup-form" class="btn btn-secondary">{{ __('cms.common.cancel') }}</button>
                    </form>
                </div>
                <form id="cancel-2fa-setup-form" method="POST" action="{{ route('admin.2fa.cancel') }}" style="display:none;">@csrf</form>
            @else
                <form id="start-2fa-form" method="POST" action="{{ route('admin.2fa.totp.start') }}">
                    @csrf
                    <div class="form-group" style="max-width:360px;">
                        <label class="form-label" for="start_2fa_pw">{{ __('cms.security.confirm_password_label') }}</label>
                        <input id="start_2fa_pw" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                    </div>
                </form>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
                    <div style="border:1px solid var(--border);border-radius:12px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
                        <div>
                            <strong>{!! cms_icon('shield', 15) !!} {{ __('cms.security.method_totp') }}</strong>
                            <p style="margin:6px 0 0;font-size:0.84rem;color:var(--text-muted);">{{ __('cms.security.method_totp_desc') }}</p>
                        </div>
                        <button type="submit" form="start-2fa-form" formaction="{{ route('admin.2fa.totp.start') }}" class="btn btn-primary btn-sm" style="width:100%;">{{ __('cms.security.setup_totp_btn') }}</button>
                    </div>

                    <div style="border:1px solid var(--border);border-radius:12px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
                        <div>
                            <strong>{!! cms_icon('mail', 15) !!} {{ __('cms.security.method_email') }}</strong>
                            <p style="margin:6px 0 0;font-size:0.84rem;color:var(--text-muted);">{{ __('cms.security.method_email_desc') }}</p>
                        </div>
                        @if($canUseEmailOtp)
                            <button type="submit" form="start-2fa-form" formaction="{{ route('admin.2fa.otp.start') }}" name="channel" value="email" class="btn btn-secondary btn-sm" style="width:100%;">{{ __('cms.security.setup_email_btn') }}</button>
                        @else
                            <span style="font-size:0.8rem;color:var(--text-muted);">{{ __('cms.security.requires_email_setup') }}</span>
                        @endif
                    </div>

                    @if($user->isSuperAdmin())
                        <div style="border:1px solid var(--border);border-radius:12px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
                            <div>
                                <strong>{!! cms_icon('send', 15) !!} {{ __('cms.security.method_telegram') }}</strong>
                                <p style="margin:6px 0 0;font-size:0.84rem;color:var(--text-muted);">{{ __('cms.security.method_telegram_desc') }}</p>
                            </div>
                            @if($canUseTelegramOtp)
                                <button type="submit" form="start-2fa-form" formaction="{{ route('admin.2fa.otp.start') }}" name="channel" value="telegram" class="btn btn-secondary btn-sm" style="width:100%;">{{ __('cms.security.setup_telegram_btn') }}</button>
                            @else
                                <span style="font-size:0.8rem;color:var(--text-muted);">{{ __('cms.security.requires_telegram_setup') }}</span>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Active Sessions Card --}}
    <div class="card" id="security-sessions" style="max-width:740px;">
        <div class="card-header">
            <h2 class="card-title">{!! cms_icon('lock', 16) !!} {{ __('cms.security.sessions_title') }}</h2>
        </div>
        <div class="card-body">
            <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.security.sessions_desc') }}</p>
            @if($sessionsAvailable && count($sessions) > 0)
                <div class="table-responsive" style="margin-bottom:16px;">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>{{ __('cms.security.device_label') }}</th>
                                <th>{{ __('cms.security.device_ip') }}</th>
                                <th>{{ __('cms.security.device_last_active') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sessions as $device)
                                <tr>
                                    <td>{{ $device['device'] }}</td>
                                    <td>{{ $device['ip'] }}</td>
                                    <td>{{ $device['last_active']->diffForHumans() }}</td>
                                    <td>
                                        @if($device['current'])
                                            <span class="badge badge-success">{{ __('cms.security.device_this') }}</span>
                                        @else
                                            <form method="POST" action="{{ route('admin.profile.sessions.destroy', $device['id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger-outline btn-sm">{{ __('cms.security.device_sign_out') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if($hasAiTokens)
                <p class="form-help">{{ __('cms.security.ai_tokens_will_end') }}</p>
            @endif
            <form method="POST" action="{{ route('admin.profile.logout-other-devices') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
                @csrf
                <div style="flex:1;min-width:220px;">
                    <label class="form-label" for="session_password">{{ __('cms.security.confirm_password_label') }}</label>
                    <input id="session_password" type="password" name="session_password" class="form-control" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-secondary">{{ __('cms.security.logout_other_devices_btn') }}</button>
            </form>
        </div>
    </div>
@endsection
