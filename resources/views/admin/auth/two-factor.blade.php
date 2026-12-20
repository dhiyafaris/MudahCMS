<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('cms.security.2fa_challenge_title') }} — {{ cms_setting('site_title', \App\Support\Cms::clientBrandName()) }}</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%232563eb'/%3E%3Cpath d='M8 23V9h3.4l4.6 7.4L20.6 9H24v14h-3.1v-8.8L16.8 20h-1.6l-4.1-5.8V23H8z' fill='%23fff'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
</head>
<body>
<div class="login-wrapper">
    <div class="login-card">
        <div style="text-align:center;margin-bottom:14px;color:var(--primary);">
            {!! cms_icon('shield', 34) !!}
        </div>
        <h1 class="login-title">{{ __('cms.security.2fa_challenge_title') }}</h1>
        <p class="login-subtitle">
            @if($method === 'email')
                {{ __('cms.security.2fa_challenge_email') }}
            @elseif($method === 'telegram')
                {{ __('cms.security.2fa_challenge_telegram') }}
            @else
                {{ __('cms.security.2fa_challenge_totp') }}
            @endif
        </p>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('2fa.verify') }}">
            @csrf
            <div class="form-group">
                <label class="form-label" for="code">{{ __('cms.security.2fa_code_label') }}</label>
                <input id="code" type="text" name="code" class="form-control" inputmode="text" autocomplete="one-time-code" placeholder="{{ __('cms.security.2fa_code_placeholder') }}" required autofocus style="font-size:1.15rem;letter-spacing:0.15em;text-align:center;font-family:monospace;">
                <span class="form-help">{{ __('cms.security.2fa_recovery_hint') }}</span>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;">
                {{ __('cms.security.verify_btn') }}
            </button>
        </form>

        @if(in_array($method, ['email', 'telegram'], true))
            <form method="POST" action="{{ route('2fa.resend') }}" style="margin-top:12px;">
                @csrf
                <button type="submit" class="btn btn-secondary" style="width:100%;">
                    {{ __('cms.security.resend_otp_btn') }}
                </button>
            </form>
        @endif

        <div style="text-align:center;margin-top:18px;font-size:14px;">
            <a href="{{ route('login') }}">&larr; {{ __('cms.security.back_to_login') }}</a>
        </div>
    </div>
</div>
</body>
</html>
