@extends('admin.layouts.app')

@section('title', __('cms.settings.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.settings.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.settings.subtitle') }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}">
        @csrf
        @method('PUT')

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.settings.section_general') }}</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="site_title">{{ __('cms.settings.site_title') }}</label>
                        <input id="site_title" type="text" name="site_title" value="{{ old('site_title', $settings['site_title'] ?? '') }}" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="site_tagline">{{ __('cms.settings.site_tagline') }}</label>
                        <input id="site_tagline" type="text" name="site_tagline" value="{{ old('site_tagline', $settings['site_tagline'] ?? '') }}" class="form-control">
                    </div>
                </div>

                <div class="form-group" data-image-picker>
                    <label class="form-label">{{ __('cms.settings.site_logo') }} ({{ __('cms.common.optional') }})</label>
                    @php($logoVal = old('site_logo', $settings['site_logo'] ?? ''))
                    <input type="hidden" name="site_logo" value="{{ $logoVal }}">

                    <div class="image-field-preview" data-image-preview style="max-width:280px;" {{ $logoVal ? '' : 'hidden' }}>
                        <img src="{{ $logoVal }}" alt="Logo preview">
                    </div>

                    <div class="btn-group">
                        <button type="button" class="btn btn-secondary btn-sm" data-choose-image>
                            {{ __('cms.common.choose_image') }}
                        </button>
                        <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $logoVal ? '' : 'hidden' }}>
                            {{ __('cms.common.remove_image') }}
                        </button>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="footer_text">{{ __('cms.settings.footer_text') }}</label>
                    <input id="footer_text" type="text" name="footer_text" value="{{ old('footer_text', $settings['footer_text'] ?? '') }}" class="form-control">
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.settings.section_contact') }}</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="phone">{{ __('cms.settings.phone') }}</label>
                        <input id="phone" type="text" name="phone" value="{{ old('phone', $settings['phone'] ?? '') }}" class="form-control" placeholder="+60 3-8888 1234">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="whatsapp">{{ __('cms.settings.whatsapp') }}</label>
                        <input id="whatsapp" type="text" name="whatsapp" value="{{ old('whatsapp', $settings['whatsapp'] ?? '') }}" class="form-control" placeholder="60123456789">
                        <span class="form-help">{{ __('cms.settings.whatsapp_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">{{ __('cms.settings.email') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $settings['email'] ?? '') }}" class="form-control" placeholder="hello@example.com">
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="address">{{ __('cms.settings.address') }}</label>
                    <textarea id="address" name="address" class="form-textarea" rows="3">{{ old('address', $settings['address'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.settings.section_social') }}</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="social_facebook">{{ __('cms.settings.social_facebook') }}</label>
                        <input id="social_facebook" type="url" name="social_facebook" value="{{ old('social_facebook', $settings['social_facebook'] ?? '') }}" class="form-control" placeholder="https://facebook.com/...">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="social_instagram">{{ __('cms.settings.social_instagram') }}</label>
                        <input id="social_instagram" type="url" name="social_instagram" value="{{ old('social_instagram', $settings['social_instagram'] ?? '') }}" class="form-control" placeholder="https://instagram.com/...">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="social_tiktok">{{ __('cms.settings.social_tiktok') }}</label>
                        <input id="social_tiktok" type="url" name="social_tiktok" value="{{ old('social_tiktok', $settings['social_tiktok'] ?? '') }}" class="form-control" placeholder="https://tiktok.com/@...">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="social_youtube">{{ __('cms.settings.social_youtube') }}</label>
                        <input id="social_youtube" type="url" name="social_youtube" value="{{ old('social_youtube', $settings['social_youtube'] ?? '') }}" class="form-control" placeholder="https://youtube.com/@...">
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="social_linkedin">{{ __('cms.settings.social_linkedin') }}</label>
                        <input id="social_linkedin" type="url" name="social_linkedin" value="{{ old('social_linkedin', $settings['social_linkedin'] ?? '') }}" class="form-control" placeholder="https://linkedin.com/company/...">
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.settings.section_seo') }}</h2>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label" for="default_meta_title">{{ __('cms.settings.default_meta_title') }}</label>
                    <input id="default_meta_title" type="text" name="default_meta_title" value="{{ old('default_meta_title', $settings['default_meta_title'] ?? '') }}" class="form-control">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="default_meta_description">{{ __('cms.settings.default_meta_description') }}</label>
                    <textarea id="default_meta_description" name="default_meta_description" class="form-textarea" rows="3">{{ old('default_meta_description', $settings['default_meta_description'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.shop.section_title') }}</h2>
            </div>
            <div class="card-body">
                <input type="hidden" name="shop_settings_present" value="1">
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="shop_currency">{{ __('cms.shop.currency') }}</label>
                        <input id="shop_currency" type="text" name="shop_currency" value="{{ old('shop_currency', $settings['shop_currency'] ?? 'RM') }}" class="form-control" maxlength="10">
                    </div>
                    <div class="form-group">
                        <label class="form-label">{{ __('cms.orders.payment') }}</label>
                        <div style="display:flex;flex-direction:column;gap:8px;padding-top:6px;">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="shop_enable_whatsapp" value="1" {{ old('shop_enable_whatsapp', ($settings['shop_enable_whatsapp'] ?? '1') !== '0') ? 'checked' : '' }}>
                                <span>{{ __('cms.shop.enable_whatsapp') }}</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="shop_enable_duitnow" value="1" {{ old('shop_enable_duitnow', ($settings['shop_enable_duitnow'] ?? '0') === '1') ? 'checked' : '' }}>
                                <span>{{ __('cms.shop.enable_duitnow') }}</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="shop_bank_name">{{ __('cms.shop.bank_name') }}</label>
                        <input id="shop_bank_name" type="text" name="shop_bank_name" value="{{ old('shop_bank_name', $settings['shop_bank_name'] ?? '') }}" class="form-control" placeholder="e.g. Maybank / CIMB">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="shop_bank_account">{{ __('cms.shop.bank_account') }}</label>
                        <input id="shop_bank_account" type="text" name="shop_bank_account" value="{{ old('shop_bank_account', $settings['shop_bank_account'] ?? '') }}" class="form-control" placeholder="e.g. 5123 4567 8901">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="shop_bank_holder">{{ __('cms.shop.bank_holder') }}</label>
                        <input id="shop_bank_holder" type="text" name="shop_bank_holder" value="{{ old('shop_bank_holder', $settings['shop_bank_holder'] ?? '') }}" class="form-control">
                    </div>
                </div>

                <div class="form-group" data-image-picker style="margin-bottom:0;">
                    <label class="form-label">{{ __('cms.shop.duitnow_qr') }}</label>
                    @php($qrVal = old('shop_duitnow_qr', $settings['shop_duitnow_qr'] ?? ''))
                    <input type="hidden" name="shop_duitnow_qr" value="{{ $qrVal }}">
                    <div class="image-field-preview" data-image-preview style="max-width:200px;" {{ $qrVal ? '' : 'hidden' }}>
                        <img src="{{ $qrVal }}" alt="DuitNow QR preview">
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-secondary btn-sm" data-choose-image>{{ __('cms.common.choose_image') }}</button>
                        <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $qrVal ? '' : 'hidden' }}>{{ __('cms.common.remove_image') }}</button>
                    </div>
                </div>
            </div>
        </div>

        @if(auth()->user()->isSuperAdmin())
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.modes.section_title') }}</h2>
                    <span class="badge badge-neutral">Super Admin</span>
                </div>
                <div class="card-body">
                    <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.modes.section_help') }}</p>

                    @php($selectedMode = old('site_mode', $currentMode ?? 'business'))
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-bottom:16px;">
                        @foreach($modes as $slug => $mode)
                            <label style="display:block;border:2px solid {{ $selectedMode === $slug ? '#2563eb' : 'var(--border)' }};border-radius:12px;padding:14px;cursor:pointer;background:{{ $selectedMode === $slug ? '#eff6ff' : '#fff' }};">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:4px;">
                                    <strong>{{ $mode['icon'] }} {{ __($mode['label_key']) }}</strong>
                                    <input type="radio" name="site_mode" value="{{ $slug }}" {{ $selectedMode === $slug ? 'checked' : '' }}>
                                </div>
                                <div style="font-size:0.84rem;color:var(--text-muted);line-height:1.45;">{{ __($mode['desc_key']) }}</div>
                            </label>
                        @endforeach
                    </div>

                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                            <input type="checkbox" name="sync_mode_theme" value="1" checked>
                            <span>{{ __('cms.modes.sync_theme_label') }}</span>
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" name="seed_mode_demo" value="1" checked>
                            <span>{{ __('cms.modes.seed_demo_label') }}</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.settings.section_technical') }}</h2>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="active_theme">{{ __('cms.settings.active_theme') }}</label>
                            <select id="active_theme" name="active_theme" class="form-select">
                                @foreach($themes as $slug => $meta)
                                    <option value="{{ $slug }}" {{ old('active_theme', $settings['active_theme'] ?? 'starter') === $slug ? 'selected' : '' }}>
                                        {{ $meta['name'] }} (themes/{{ $slug }}) — v{{ $meta['version'] }}
                                    </option>
                                @endforeach
                            </select>
                            <span class="form-help">{{ __('cms.settings.active_theme_help') }}</span>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label class="form-label" for="site_locale">{{ __('cms.settings.site_locale') }}</label>
                            <select id="site_locale" name="site_locale" class="form-select">
                                @foreach($locales as $code => $label)
                                    <option value="{{ $code }}" {{ old('site_locale', $settings['site_locale'] ?? 'en') === $code ? 'selected' : '' }}>
                                        {{ $label }} ({{ $code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
    </form>
@endsection
