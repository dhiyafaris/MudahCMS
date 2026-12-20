<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('cms.auth.forgot_title') }} — {{ cms_setting('site_title', __('cms.app_name')) }}</title>
    <link rel="icon" href="{{ \App\Support\Cms::faviconHref(\App\Support\Cms::clientBrandName()) }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <h1 class="login-title">{{ __('cms.auth.forgot_title') }}</h1>
        <p class="login-subtitle">{{ __('cms.auth.forgot_subtitle') }}</p>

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

        <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <div class="form-group">
                <label class="form-label" for="email">{{ __('cms.auth.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus autocomplete="email">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">{{ __('cms.auth.send_reset_link') }}</button>
        </form>
        <div style="margin-top:20px;text-align:center;">
            <a href="{{ route('login') }}">&larr; {{ __('cms.auth.back_to_login') }}</a>
        </div>
    </div>
</div>
</body>
</html>
