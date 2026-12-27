@extends('admin.layouts.app')

@section('title', __('cms.studio.design_title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.studio.design_title') }}</h1>
            <p class="page-subtitle">{{ __('cms.studio.design_subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-secondary">
                {{ __('cms.nav.view_website') }} &#8599;
            </a>
            <form method="POST" action="{{ route('admin.design.reset') }}" data-confirm="{{ __('cms.design.confirm_reset') }}">
                @csrf
                <button type="submit" class="btn btn-danger-outline">{{ __('cms.studio.reset_tokens_btn') }}</button>
            </form>
        </div>
    </div>

    @include('admin.partials.jump-nav')

    @if(!empty($theme['presets']))
        <div class="card" id="presets" data-jump="{{ __('cms.jump.presets') }}">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.presets_title') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.studio.presets_help') }}</p>
                <div style="display:flex;flex-wrap:wrap;gap:10px;">
                    @foreach($theme['presets'] as $presetKey => $presetDef)
                        @php
                            $swatch = $presetDef['tokens']['accent_color'] ?? '#1d4ed8';
                            $bgSwatch = $presetDef['tokens']['bg_color'] ?? '#ffffff';
                        @endphp
                        <form method="POST" action="{{ route('admin.design.preset') }}">
                            @csrf
                            <input type="hidden" name="preset" value="{{ $presetKey }}">
                            <button type="submit" class="btn btn-secondary" style="display:inline-flex;align-items:center;gap:8px;">
                                <span style="display:inline-flex;width:22px;height:22px;border-radius:999px;overflow:hidden;border:1px solid rgba(15,23,42,0.2);">
                                    <span style="flex:1;background:{{ $swatch }};"></span>
                                    <span style="flex:1;background:{{ $bgSwatch }};"></span>
                                </span>
                                <span>{{ $presetDef['label'] ?? $presetKey }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.design.update') }}" data-save-bar>
        @csrf
        @method('PUT')
        <input type="hidden" name="edit_version" value="{{ \App\Support\SettingsVersion::forForm('design', $errors) }}">
        <input type="hidden" name="typo_layout_present" value="1">

        @if(!empty($theme['tokens_schema']))
            <div class="card" id="theme-colors" data-jump="{{ __('cms.jump.colors') }}">
                <div class="card-header">
                    <h2 class="card-title">{{ $theme['name'] ?? __('cms.studio.active_badge') }} (<code>themes/{{ $theme['slug'] ?? 'starter' }}</code>)</h2>
                    <span class="badge badge-success">{{ __('cms.studio.safe_badge') }}</span>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        @foreach($theme['tokens_schema'] as $key => $def)
                            @php
                                $type = $def['type'] ?? 'text';
                                $val = old('tokens.'.$key, $tokens[$key] ?? ($def['default'] ?? ''));
                            @endphp
                            <div class="form-group">
                                <label class="form-label" for="token-{{ $key }}">{{ $def['label'] ?? $key }}</label>
                                @if($type === 'color')
                                    <div style="display:flex;align-items:center;gap:12px;">
                                        <input
                                            id="token-{{ $key }}"
                                            type="color"
                                            name="tokens[{{ $key }}]"
                                            value="{{ $val }}"
                                            data-color-picker
                                            style="width:62px;height:46px;padding:3px;border:1.5px solid var(--border);border-radius:8px;cursor:pointer;background:#fff;"
                                        >
                                        <span class="badge badge-neutral" data-color-hex style="font-family:monospace;">{{ $val }}</span>
                                    </div>
                                @elseif($type === 'select' && !empty($def['options']))
                                    <select id="token-{{ $key }}" name="tokens[{{ $key }}]" class="form-select">
                                        @foreach($def['options'] as $optVal => $optLabel)
                                            <option value="{{ $optVal }}" {{ $val === (string) $optVal ? 'selected' : '' }}>
                                                {{ $optLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <input id="token-{{ $key }}" type="text" name="tokens[{{ $key }}]" value="{{ $val }}" class="form-control">
                                @endif
                                @if(!empty($def['css_var']))
                                    <span class="form-help">{{ __('cms.design.css_token') }} <code>{{ $def['css_var'] }}</code></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        @php
            $headingFont = old('heading_font', $typoLayout['heading_font'] ?? 'default');
            $headingCustom = old('heading_font_custom', $typoLayout['heading_font_custom'] ?? '');
            $bodyFont = old('body_font', $typoLayout['body_font'] ?? 'default');
            $bodyCustom = old('body_font_custom', $typoLayout['body_font_custom'] ?? '');
            $pageAlign = old('page_align', $typoLayout['page_align'] ?? 'left');
            $containerWidth = old('container_width', $typoLayout['container_width'] ?? '1140px');
            $headerStyle = old('header_style', $typoLayout['header_style'] ?? 'classic');
            $cardStyle = old('card_style', $typoLayout['card_style'] ?? 'bordered');
            $buttonStyle = old('button_style', $typoLayout['button_style'] ?? 'rounded');
            // Options the active theme sets itself ("fixed_layout" in its theme.json).
            $fixedLayout = (array) ($theme['manifest']['fixed_layout'] ?? []);
        @endphp

        <div class="card" id="typography" data-jump="{{ __('cms.jump.fonts') }}">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('type', 16) !!} {{ __('cms.design.typography_title') }}</h2>
                <span class="badge badge-neutral">Google Fonts</span>
            </div>
            <div class="card-body">
                <p style="margin-top:0;margin-bottom:16px;color:var(--text-muted);font-size:0.93rem;">
                    {{ __('cms.design.typography_help') }}
                </p>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="heading_font">{{ __('cms.design.heading_font') }}</label>
                        <select id="heading_font" name="heading_font" class="form-select">
                            @foreach($fontLibrary as $fontKey => $fontDef)
                                <option value="{{ $fontKey }}" {{ $headingFont === $fontKey ? 'selected' : '' }}>
                                    {{ $fontKey === 'default' ? __('cms.design.font_theme_default') : $fontDef['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="heading_font_custom">{{ __('cms.design.custom_google_font_heading') }}</label>
                        <input
                            id="heading_font_custom"
                            type="text"
                            name="heading_font_custom"
                            value="{{ $headingCustom }}"
                            class="form-control"
                            placeholder="{{ __('cms.common.eg', ['example' => __('cms.design.font_custom_example', ['font' => 'Syne'])]) }}"
                        >
                        <span class="form-help">{{ __('cms.design.custom_google_font_help') }}</span>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="body_font">{{ __('cms.design.body_font') }}</label>
                        <select id="body_font" name="body_font" class="form-select">
                            @foreach($fontLibrary as $fontKey => $fontDef)
                                <option value="{{ $fontKey }}" {{ $bodyFont === $fontKey ? 'selected' : '' }}>
                                    {{ $fontKey === 'default' ? __('cms.design.font_theme_default') : $fontDef['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="body_font_custom">{{ __('cms.design.custom_google_font_body') }}</label>
                        <input
                            id="body_font_custom"
                            type="text"
                            name="body_font_custom"
                            value="{{ $bodyCustom }}"
                            class="form-control"
                            placeholder="{{ __('cms.common.eg', ['example' => __('cms.design.font_custom_example', ['font' => 'Lexend'])]) }}"
                        >
                        <span class="form-help">{{ __('cms.design.custom_google_font_help') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" id="page-layout" data-jump="{{ __('cms.jump.layout') }}">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('layout', 16) !!} {{ __('cms.design.layout_title') }}</h2>
            </div>
            <div class="card-body">
                <p style="margin-top:0;margin-bottom:16px;color:var(--text-muted);font-size:0.93rem;">
                    {{ __('cms.design.layout_help') }}
                </p>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">{{ __('cms.design.page_alignment') }}</label>
                        <div class="align-choice-grid">
                            @foreach(['left' => __('cms.design.align_left'), 'center' => __('cms.design.align_center'), 'right' => __('cms.design.align_right')] as $alignVal => $alignLabel)
                                <label class="align-choice {{ $pageAlign === $alignVal ? 'is-selected' : '' }}">
                                    <input type="radio" name="page_align" value="{{ $alignVal }}" {{ $pageAlign === $alignVal ? 'checked' : '' }}>
                                    <span>{{ $alignLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="container_width">{{ __('cms.design.container_width') }}</label>
                        <select id="container_width" name="container_width" class="form-select">
                            <option value="960px" {{ $containerWidth === '960px' ? 'selected' : '' }}>{{ __('cms.design.width_compact') }} (960px)</option>
                            <option value="1140px" {{ $containerWidth === '1140px' ? 'selected' : '' }}>{{ __('cms.design.width_standard') }} (1140px)</option>
                            <option value="1320px" {{ $containerWidth === '1320px' ? 'selected' : '' }}>{{ __('cms.design.width_wide') }} (1320px)</option>
                        </select>
                        @if(in_array('container_width', $fixedLayout, true))
                            <span class="form-help">{{ __('cms.design.width_builder_only') }}</span>
                        @endif
                    </div>

                    @if(in_array('header_style', $fixedLayout, true))
                        <input type="hidden" name="header_style" value="{{ $headerStyle }}">
                    @else
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="header_style">{{ __('cms.design.header_style') }}</label>
                        <select id="header_style" name="header_style" class="form-select">
                            <option value="classic" {{ $headerStyle === 'classic' ? 'selected' : '' }}>{{ __('cms.design.header_classic') }}</option>
                            <option value="centered" {{ $headerStyle === 'centered' ? 'selected' : '' }}>{{ __('cms.design.header_centered') }}</option>
                        </select>
                    </div>
                    @endif

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="card_style">{{ __('cms.design.card_style') }}</label>
                        <select id="card_style" name="card_style" class="form-select">
                            <option value="bordered" {{ $cardStyle === 'bordered' ? 'selected' : '' }}>{{ __('cms.design.card_bordered') }}</option>
                            <option value="elevated" {{ $cardStyle === 'elevated' ? 'selected' : '' }}>{{ __('cms.design.card_elevated') }}</option>
                            <option value="flat" {{ $cardStyle === 'flat' ? 'selected' : '' }}>{{ __('cms.design.card_flat') }}</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="button_style">{{ __('cms.design.button_style') }}</label>
                        <select id="button_style" name="button_style" class="form-select">
                            <option value="sharp" {{ $buttonStyle === 'sharp' ? 'selected' : '' }}>{{ __('cms.design.btn_sharp') }}</option>
                            <option value="soft" {{ $buttonStyle === 'soft' ? 'selected' : '' }}>{{ __('cms.design.btn_soft') }}</option>
                            <option value="rounded" {{ $buttonStyle === 'rounded' ? 'selected' : '' }}>{{ __('cms.design.btn_rounded') }}</option>
                            <option value="pill" {{ $buttonStyle === 'pill' ? 'selected' : '' }}>{{ __('cms.design.btn_pill') }}</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        @php
            $fc = $footerConfig ?? [];
            $fLogoMode = old('footer_logo_mode', $fc['logo_mode'] ?? 'none');
            $fLogoUrl = old('footer_logo_url', $fc['logo_url'] ?? '');
            $fLogoHeight = (int) old('footer_logo_height', $fc['logo_height'] ?? 32);
            $fDesc = old('footer_description', $fc['description'] ?? '');
            $fCopyright = old('footer_copyright', $fc['copyright'] ?? '');
            $fBgColor = old('footer_bg_color', $fc['bg_color'] ?? '#0f172a');
            $fTextColor = old('footer_text_color', $fc['text_color'] ?? '#cbd5e1');
            $fSize = old('footer_size', $fc['size'] ?? 'normal');
            $fAlign = old('footer_align', $fc['align'] ?? 'left');
            $fShowAutoNav = cms_ticked('footer_show_auto_nav', $fc['show_auto_nav'] ?? true, 'footer_config_present');
            $fShowContact = cms_ticked('footer_show_contact', $fc['show_contact'] ?? true, 'footer_config_present');
            $fShowSocials = cms_ticked('footer_show_socials', $fc['show_socials'] ?? true, 'footer_config_present');
            $fLinks = is_array($fc['links'] ?? null) ? $fc['links'] : [];
            // The form came back (someone else saved, for example): show the rows it had, even when that is none.
            if (old('footer_config_present')) {
                $fLinks = [];
                foreach ((array) old('footer_link_labels', []) as $i => $oldLabel) {
                    $fLinks[] = ['label' => (string) $oldLabel, 'url' => (string) old('footer_link_urls.'.$i), 'new_tab' => (bool) old('footer_link_new_tabs.'.$i)];
                }
            }
        @endphp

        <div class="card" id="footer-customizer" data-jump="{{ __('cms.jump.footer') }}">
            <div class="card-header">
                <h2 class="card-title">{!! cms_icon('layout', 16) !!} {{ __('cms.footer.title') }}</h2>
                <span class="badge badge-neutral">{{ __('cms.footer.badge') }}</span>
            </div>
            <div class="card-body">
                <input type="hidden" name="footer_config_present" value="1">
                <p style="margin-top:0;margin-bottom:18px;color:var(--text-muted);font-size:0.93rem;">
                    {{ __('cms.footer.subtitle') }}
                </p>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="footer_logo_mode">{{ __('cms.footer.logo_mode') }}</label>
                        <select id="footer_logo_mode" name="footer_logo_mode" class="form-select">
                            <option value="none" {{ $fLogoMode === 'none' ? 'selected' : '' }}>{{ __('cms.footer.logo_none') }}</option>
                            <option value="site" {{ $fLogoMode === 'site' ? 'selected' : '' }}>{{ __('cms.footer.logo_site') }}</option>
                            <option value="custom" {{ $fLogoMode === 'custom' ? 'selected' : '' }}>{{ __('cms.footer.logo_custom') }}</option>
                        </select>
                        <span class="form-help">{{ __('cms.footer.logo_help') }}</span>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="footer_logo_height">{{ __('cms.footer.logo_height') }}</label>
                        <select id="footer_logo_height" name="footer_logo_height" class="form-select">
                            @foreach([24 => '24px ('.__('cms.footer.height_mini').')', 32 => '32px ('.__('cms.footer.height_small').')', 40 => '40px ('.__('cms.footer.height_medium').')', 52 => '52px ('.__('cms.footer.height_large').')', 64 => '64px (XL)'] as $hPx => $hLabel)
                                <option value="{{ $hPx }}" {{ $fLogoHeight === $hPx ? 'selected' : '' }}>{{ $hLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-group" id="footer-custom-logo-wrap" data-image-picker {{ $fLogoMode === 'custom' ? '' : 'hidden' }}>
                    <label class="form-label">{{ __('cms.footer.custom_logo_label') }}</label>
                    <input type="hidden" name="footer_logo_url" value="{{ $fLogoUrl }}">
                    <div class="image-field-preview" data-image-preview style="max-width:220px;" {{ $fLogoUrl ? '' : 'hidden' }}>
                        <img src="{{ $fLogoUrl ? \App\Support\Cms::resolvePublicUrl($fLogoUrl) : '' }}" alt="{{ __('cms.footer.logo_preview_alt') }}">
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-secondary btn-sm" data-choose-image>
                            {{ __('cms.common.choose_image') }}
                        </button>
                        <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $fLogoUrl ? '' : 'hidden' }}>
                            {{ __('cms.common.remove_image') }}
                        </button>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="footer_bg_color">{{ __('cms.footer.bg_color') }}</label>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <input id="footer_bg_color" type="color" name="footer_bg_color" value="{{ $fBgColor }}" data-color-picker style="width:62px;height:46px;padding:3px;border:1.5px solid var(--border);border-radius:8px;cursor:pointer;background:#fff;">
                            <span class="badge badge-neutral" data-color-hex style="font-family:monospace;">{{ $fBgColor }}</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="footer_text_color">{{ __('cms.footer.text_color') }}</label>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <input id="footer_text_color" type="color" name="footer_text_color" value="{{ $fTextColor }}" data-color-picker style="width:62px;height:46px;padding:3px;border:1.5px solid var(--border);border-radius:8px;cursor:pointer;background:#fff;">
                            <span class="badge badge-neutral" data-color-hex style="font-family:monospace;">{{ $fTextColor }}</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">{{ __('cms.footer.size') }}</label>
                        <div class="align-choice-grid">
                            @foreach(['compact' => __('cms.footer.size_compact'), 'normal' => __('cms.footer.size_normal'), 'spacious' => __('cms.footer.size_spacious')] as $szVal => $szLabel)
                                <label class="align-choice {{ $fSize === $szVal ? 'is-selected' : '' }}">
                                    <input type="radio" name="footer_size" value="{{ $szVal }}" {{ $fSize === $szVal ? 'checked' : '' }}>
                                    <span>{{ $szLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">{{ __('cms.footer.alignment') }}</label>
                        <div class="align-choice-grid">
                            @foreach(['left' => __('cms.design.align_left'), 'center' => __('cms.design.align_center'), 'right' => __('cms.design.align_right')] as $alVal => $alLabel)
                                <label class="align-choice {{ $fAlign === $alVal ? 'is-selected' : '' }}">
                                    <input type="radio" name="footer_align" value="{{ $alVal }}" {{ $fAlign === $alVal ? 'checked' : '' }}>
                                    <span>{{ $alLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="footer_description">{{ __('cms.footer.description') }}</label>
                        <textarea id="footer_description" name="footer_description" class="form-textarea" rows="2" placeholder="{{ __('cms.footer.description_placeholder') }}">{{ $fDesc }}</textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="footer_copyright">{{ __('cms.footer.copyright') }}</label>
                        <input id="footer_copyright" type="text" name="footer_copyright" value="{{ $fCopyright }}" class="form-control" placeholder="{{ __('cms.footer.copyright_placeholder') }}">
                        <span class="form-help">{{ __('cms.footer.copyright_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">{{ __('cms.footer.visibility_title') }}</label>
                    <div style="display:flex;flex-wrap:wrap;gap:20px;">
                        <label class="form-check">
                            <input type="checkbox" name="footer_show_auto_nav" value="1" {{ $fShowAutoNav ? 'checked' : '' }}>
                            <span>{{ __('cms.footer.show_auto_nav') }}</span>
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="footer_show_contact" value="1" {{ $fShowContact ? 'checked' : '' }}>
                            <span>{{ __('cms.footer.show_contact') }}</span>
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="footer_show_socials" value="1" {{ $fShowSocials ? 'checked' : '' }}>
                            <span>
                                {{ __('cms.footer.show_socials', ['count' => $socialsCount ?? 0]) }}
                                <a href="{{ route('admin.settings.edit') }}#social-settings" style="font-weight:700;margin-left:4px;">({{ __('cms.footer.manage_socials') }})</a>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px;">
                        <label class="form-label" style="margin:0;">{{ __('cms.footer.custom_links_title') }}</label>
                        <button type="button" id="add-footer-link-btn" class="btn btn-secondary btn-sm">+ {{ __('cms.footer.add_link') }}</button>
                    </div>
                    <span class="form-help" style="margin-top:0;margin-bottom:10px;">{{ __('cms.footer.custom_links_help') }}</span>

                    <div id="footer-links-repeater" style="display:grid;gap:10px;">
                        @foreach($fLinks as $lIdx => $fLink)
                            <div class="footer-link-row" data-footer-link-row style="display:grid;grid-template-columns:1fr 1.3fr auto auto;gap:8px;align-items:center;">
                                <input type="text" name="footer_link_labels[{{ $lIdx }}]" value="{{ $fLink['label'] }}" class="form-control" placeholder="{{ __('cms.footer.link_label_placeholder') }}">
                                <input type="text" name="footer_link_urls[{{ $lIdx }}]" value="{{ $fLink['url'] }}" class="form-control" placeholder="{{ __('cms.footer.link_url_placeholder') }}">
                                <label class="form-check" style="margin:0;white-space:nowrap;font-size:13px;">
                                    <input type="checkbox" name="footer_link_new_tabs[{{ $lIdx }}]" value="1" {{ !empty($fLink['new_tab']) ? 'checked' : '' }}>
                                    <span>{{ __('cms.footer.new_tab') }}</span>
                                </label>
                                <button type="button" class="btn btn-danger-outline btn-sm" data-remove-footer-link>&times;</button>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div style="margin-bottom:24px;">
            <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
        </div>
    </form>

    <script nonce="{{ cms_csp_nonce() }}">
        document.querySelectorAll('[data-color-picker]').forEach(function (input) {
            input.addEventListener('input', function () {
                const badge = input.parentElement && input.parentElement.querySelector('[data-color-hex]');
                if (badge) badge.textContent = input.value;
            });
        });
        document.querySelectorAll('.align-choice-grid').forEach(function (grid) {
            grid.querySelectorAll('.align-choice input[type="radio"]').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    grid.querySelectorAll('.align-choice').forEach(function (lbl) {
                        const r = lbl.querySelector('input[type="radio"]');
                        lbl.classList.toggle('is-selected', !!(r && r.checked));
                    });
                });
            });
        });
        (function () {
            const logoModeSelect = document.getElementById('footer_logo_mode');
            const customLogoWrap = document.getElementById('footer-custom-logo-wrap');
            if (logoModeSelect && customLogoWrap) {
                logoModeSelect.addEventListener('change', function () {
                    customLogoWrap.hidden = logoModeSelect.value !== 'custom';
                });
            }

            const repeater = document.getElementById('footer-links-repeater');
            const addBtn = document.getElementById('add-footer-link-btn');
            if (!repeater || !addBtn) return;

            let nextIndex = repeater.querySelectorAll('[data-footer-link-row]').length;

            const bindRemove = (row) => {
                const btn = row.querySelector('[data-remove-footer-link]');
                if (btn) btn.addEventListener('click', () => row.remove());
            };
            repeater.querySelectorAll('[data-footer-link-row]').forEach(bindRemove);

            addBtn.addEventListener('click', function () {
                const idx = nextIndex++;
                const row = document.createElement('div');
                row.className = 'footer-link-row';
                row.setAttribute('data-footer-link-row', '');
                row.style.cssText = 'display:grid;grid-template-columns:1fr 1.3fr auto auto;gap:8px;align-items:center;';
                row.innerHTML = `
                    <input type="text" name="footer_link_labels[${idx}]" class="form-control" placeholder="{{ __('cms.footer.link_label_placeholder') }}">
                    <input type="text" name="footer_link_urls[${idx}]" class="form-control" placeholder="{{ __('cms.footer.link_url_placeholder') }}">
                    <label class="form-check" style="margin:0;white-space:nowrap;font-size:13px;">
                        <input type="checkbox" name="footer_link_new_tabs[${idx}]" value="1">
                        <span>{{ __('cms.footer.new_tab') }}</span>
                    </label>
                    <button type="button" class="btn btn-danger-outline btn-sm" data-remove-footer-link>&times;</button>
                `;
                bindRemove(row);
                repeater.appendChild(row);
            });
        })();
    </script>

    @if($revisions->isNotEmpty())
        <div class="card" id="design-history" data-jump="{{ __('cms.jump.history') }}">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.nav.revisions') }}</h2>
            </div>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>{{ __('cms.design.col_snapshot') }}</th>
                            <th>{{ __('cms.common.created_at') }}</th>
                            <th>{{ __('cms.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($revisions as $rev)
                            <tr>
                                <td><strong>{{ $rev->label }}</strong></td>
                                <td>{{ \App\Support\Cms::localTime($rev->created_at)->format('d M Y, H:i') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.revisions.restore', $rev) }}" data-confirm="{{ __('cms.revisions.confirm_restore') }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('cms.revisions.restore_btn') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
