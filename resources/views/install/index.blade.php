<!DOCTYPE html>
<html lang="{{ $selectedLocale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('cms.install.title') }} — {{ __('cms.app_name') }}</title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%232563eb'/%3E%3Cpath d='M8 23V9h3.4l4.6 7.4L20.6 9H24v14h-3.1v-8.8L16.8 20h-1.6l-4.1-5.8V23H8z' fill='%23fff'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ cms_asset('cms-assets/admin.css') }}">
    <style>
        .install-wrap { max-width: 920px; margin: 32px auto; padding: 0 18px 48px; }
        .install-header { text-align: center; margin-bottom: 24px; }
        .install-lang-bar { display: flex; justify-content: center; gap: 8px; margin-bottom: 16px; }
        .mode-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 14px; }
        .mode-card { position: relative; display: block; border: 2px solid var(--border, #e2e8f0); border-radius: 14px; padding: 16px; cursor: pointer; background: #fff; transition: border-color .15s, box-shadow .15s, transform .15s; }
        .mode-card:hover { border-color: #2563eb; transform: translateY(-1px); }
        .mode-card input[type="radio"] { position: absolute; top: 14px; right: 14px; width: 18px; height: 18px; accent-color: #2563eb; }
        .mode-card:has(input:checked) { border-color: #2563eb; background: #eff6ff; box-shadow: 0 6px 18px rgba(37, 99, 235, 0.12); }
        .mode-icon { width: 38px; height: 38px; border-radius: 10px; background: #f1f5f9; color: #0f172a; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 10px; }
        .mode-card:has(input:checked) .mode-icon { background: #2563eb; color: #fff; }
        .mode-title { font-weight: 800; font-size: 1rem; color: #0f172a; margin-bottom: 4px; padding-right: 26px; }
        .mode-desc { font-size: 0.87rem; color: #475569; line-height: 1.45; margin: 0; }
    </style>
</head>
<body style="background:#f1f5f9;">
<div class="install-wrap">
    <div class="install-header">
        <div class="install-lang-bar">
            @foreach($locales as $code => $label)
                <a href="{{ route('install.show', ['lang' => $code]) }}"
                   class="btn btn-sm {{ $selectedLocale === $code ? 'btn-primary' : 'btn-secondary' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
        <h1 class="page-title" style="font-size:1.85rem;margin-bottom:6px;">{{ __('cms.install.title') }}</h1>
        <p class="page-subtitle" style="margin:0;">{{ __('cms.install.subtitle') }}</p>
    </div>

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('install.store') }}">
        @csrf
        <input type="hidden" name="site_locale" value="{{ old('site_locale', $selectedLocale) }}">

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.install.step_concept') }}</h2>
            </div>
            <div class="card-body">
                @php($chosenMode = old('site_mode', 'business'))
                <div class="mode-grid">
                    @foreach($modes as $slug => $mode)
                        <label class="mode-card">
                            <input type="radio" name="site_mode" value="{{ $slug }}" {{ $chosenMode === $slug ? 'checked' : '' }} required>
                            <div class="mode-icon">{!! cms_icon($mode['icon'], 20) !!}</div>
                            <div class="mode-title">{{ __($mode['label_key']) }}</div>
                            <p class="mode-desc">{{ __($mode['desc_key']) }}</p>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.install.step_site') }}</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="site_title">{{ __('cms.settings.site_title') }}</label>
                        <input id="site_title" type="text" name="site_title" value="{{ old('site_title') }}" class="form-control" placeholder="e.g. Kopi Sentral KL" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="site_tagline">{{ __('cms.settings.site_tagline') }}</label>
                        <input id="site_tagline" type="text" name="site_tagline" value="{{ old('site_tagline') }}" class="form-control" placeholder="e.g. Freshly brewed daily in Kuala Lumpur">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" for="site_url">{{ __('cms.install.site_url') }}</label>
                        <input id="site_url" type="url" name="site_url" value="{{ old('site_url', $suggestedUrl) }}" class="form-control" placeholder="https://yourdomain.com" required>
                        <small style="color:#64748b;">{{ __('cms.install.site_url_help') }}</small>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="whatsapp">{{ __('cms.settings.whatsapp') }} ({{ __('cms.common.optional') }})</label>
                        <input id="whatsapp" type="text" name="whatsapp" value="{{ old('whatsapp') }}" class="form-control" placeholder="60123456789">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="email">{{ __('cms.settings.email') }} ({{ __('cms.common.optional') }})</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="hello@example.com">
                        <small style="color:#64748b;">{{ __('cms.settings.email_help') }}</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.install.step_admin') }}</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="admin_name">{{ __('cms.users.name') }}</label>
                        <input id="admin_name" type="text" name="admin_name" value="{{ old('admin_name', 'Super Admin') }}" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="admin_email">{{ __('cms.auth.email') }}</label>
                        <input id="admin_email" type="email" name="admin_email" value="{{ old('admin_email') }}" class="form-control" placeholder="admin@yourdomain.com" required>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="admin_password">{{ __('cms.auth.password') }}</label>
                        <input id="admin_password" type="password" name="admin_password" class="form-control" minlength="8" required>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="admin_password_confirmation">{{ __('cms.users.password_confirm') }}</label>
                        <input id="admin_password_confirmation" type="password" name="admin_password_confirmation" class="form-control" minlength="8" required>
                    </div>
                </div>

                <label style="display:flex;align-items:center;gap:10px;margin-top:18px;font-weight:600;cursor:pointer;">
                    <input type="checkbox" name="load_demo" value="1" {{ old('load_demo', '1') ? 'checked' : '' }} style="width:18px;height:18px;">
                    <span>{{ __('cms.install.load_demo') }}</span>
                </label>
            </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;padding:14px;font-size:1.05rem;">
            {{ __('cms.install.submit_btn') }} &rarr;
        </button>
    </form>
</div>
</body>
</html>
