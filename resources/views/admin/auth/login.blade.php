<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('cms.auth.login_title') }} — {{ cms_setting('site_title', __('cms.app_name')) }}</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%230f172a'/%3E%3Ctext x='50%25' y='54%25' dominant-baseline='middle' text-anchor='middle' fill='%23fff' font-family='system-ui,sans-serif' font-size='18' font-weight='700'%3EM%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <h1 class="login-title">{{ __('cms.auth.login_title') }}</h1>
        <p class="login-subtitle">{{ __('cms.auth.login_subtitle') }}</p>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf

            <div class="form-group">
                <label class="form-label" for="email">{{ __('cms.auth.email') }}</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    class="form-control"
                    required
                    autofocus
                    autocomplete="email"
                >
            </div>

            <div class="form-group">
                <label class="form-label" for="password">{{ __('cms.auth.password') }}</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    class="form-control"
                    required
                    autocomplete="current-password"
                >
            </div>

            <div class="form-group">
                <label class="form-check">
                    <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                    <span>{{ __('cms.auth.remember_me') }}</span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;">
                {{ __('cms.auth.sign_in') }}
            </button>
        </form>

        @if(\App\Support\NotificationService::emailEnabled())
            <div style="margin-top:14px;text-align:center;">
                <a href="{{ route('password.request') }}">{{ __('cms.auth.forgot_link') }}</a>
            </div>
        @endif

        <div style="margin-top:20px;text-align:center;">
            <a href="{{ route('home') }}">&larr; {{ __('cms.auth.back_to_site') }}</a>
        </div>
    </div>
</div>
</body>
</html>
