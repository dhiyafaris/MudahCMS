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

        @if(auth()->user()->isSuperAdmin())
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
