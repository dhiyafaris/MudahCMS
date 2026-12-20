<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('cms.auth.reset_title') }} — {{ cms_setting('site_title', __('cms.app_name')) }}</title>
    <link rel="icon" href="{{ \App\Support\Cms::faviconHref(\App\Support\Cms::clientBrandName()) }}">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
</head>
<body>
<div class="login-page">
    <div class="login-card">
        <h1 class="login-title">{{ __('cms.auth.reset_title') }}</h1>
        <p class="login-subtitle">{{ __('cms.auth.reset_subtitle') }}</p>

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

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="form-group">
                <label class="form-label" for="email">{{ __('cms.auth.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="form-control" required autocomplete="email">
            </div>
            <div class="form-group">
                <label class="form-label" for="password">{{ __('cms.auth.new_password') }}</label>
                <input id="password" type="password" name="password" class="form-control" required autofocus autocomplete="new-password">
            </div>
            <div class="form-group">
                <label class="form-label" for="password_confirmation">{{ __('cms.auth.confirm_new_password') }}</label>
                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">{{ __('cms.auth.save_new_password') }}</button>
        </form>
        <div style="margin-top:20px;text-align:center;">
            <a href="{{ route('login') }}">&larr; {{ __('cms.auth.back_to_login') }}</a>
        </div>
    </div>
</div>
</body>
</html>
