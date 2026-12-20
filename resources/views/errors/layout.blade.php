@php
    // An error page must still show when the database is the problem: every lookup is guarded.
    try {
        $siteName = (string) \App\Support\Cms::setting('site_title', '');
        $favicon = \App\Support\Cms::faviconHref($siteName);
    } catch (\Throwable) {
        $siteName = '';
        $favicon = null;
    }
    try {
        $homeUrl = url('/');
    } catch (\Throwable) {
        $homeUrl = rtrim(request()->getBasePath(), '/').'/';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title'){{ $siteName !== '' ? ' — '.$siteName : '' }}</title>
    @if($favicon)
        <link rel="icon" href="{{ $favicon }}">
    @endif
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #f8fafc; color: #0f172a; }
        main { max-width: 440px; text-align: center; }
        .code { font-size: 14px; font-weight: 700; letter-spacing: .12em; color: #64748b; margin: 0 0 12px; }
        h1 { font-size: 26px; line-height: 1.25; margin: 0 0 12px; }
        p { margin: 0 0 24px; line-height: 1.6; color: #475569; }
        a.btn { display: inline-block; padding: 10px 20px; border-radius: 8px; background: #0f172a; color: #fff; text-decoration: none; font-weight: 600; }
        .site { margin-top: 32px; font-size: 13px; color: #94a3b8; }
        @media (prefers-color-scheme: dark) {
            body { background: #0f172a; color: #f1f5f9; }
            p { color: #cbd5e1; }
            a.btn { background: #f1f5f9; color: #0f172a; }
        }
    </style>
</head>
<body>
    <main>
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="btn" href="{{ $homeUrl }}">{{ __('cms.errors.home') }}</a>
        @if($siteName !== '')
            <div class="site">{{ $siteName }}</div>
        @endif
    </main>
</body>
</html>
