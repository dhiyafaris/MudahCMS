@extends('admin.layouts.app')

@section('title', __('cms.settings.title'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('cms.settings.title') }}</h1>
            <p class="page-subtitle">{{ __('cms.settings.subtitle') }}</p>
        </div>
    </div>

    @include('admin.partials.jump-nav')

    <form method="POST" action="{{ route('admin.settings.update') }}" data-save-bar>
        @csrf
        @method('PUT')
        <input type="hidden" name="edit_version" value="{{ \App\Support\SettingsVersion::forForm('settings', $errors) }}">

        <div class="card" id="general-section" data-jump="{{ __('cms.jump.general') }}">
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
                    <div class="form-group">
                        <label class="form-label" for="site_timezone">{{ __('cms.settings.site_timezone') }}</label>
                        <select id="site_timezone" name="site_timezone" class="form-control">
                            @foreach(timezone_identifiers_list() as $zone)
                                <option value="{{ $zone }}" @selected(old('site_timezone', \App\Support\Cms::siteTimezone()) === $zone)>{{ $zone }}</option>
                            @endforeach
                        </select>
                        <span class="form-help">{{ __('cms.settings.site_timezone_help') }}</span>
                    </div>
                </div>

                <div class="form-group" data-image-picker>
                    <label class="form-label">{{ __('cms.settings.site_logo') }} ({{ __('cms.common.optional') }})</label>
                    @php
                        $logoVal = old('site_logo', $settings['site_logo'] ?? '');
                    @endphp
                    <input type="hidden" name="site_logo" value="{{ $logoVal }}">

                    <div class="image-field-preview" data-image-preview style="max-width:280px;" {{ $logoVal ? '' : 'hidden' }}>
                        <img src="{{ $logoVal ? \App\Support\Cms::resolvePublicUrl($logoVal) : '' }}" alt="{{ __('cms.settings.logo_preview_alt') }}">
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
                    <span class="form-help">
                        {{ __('cms.footer.settings_shortcut_help') }}
                        <a href="{{ route('admin.design.customize') }}#footer-customizer" style="font-weight:700;">{{ __('cms.footer.open_customizer_link') }} &rarr;</a>
                    </span>
                </div>
            </div>
        </div>

        <div class="card" id="contact-section" data-jump="{{ __('cms.jump.contact') }}">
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
                    <span class="form-help">{{ __('cms.settings.email_help') }}</span>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="address">{{ __('cms.settings.address') }}</label>
                    <textarea id="address" name="address" class="form-textarea" rows="3">{{ old('address', $settings['address'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        <div class="card" id="social-settings" data-jump="{{ __('cms.jump.social') }}">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.settings.section_social') }}</h2>
            </div>
            <div class="card-body">
                <input type="hidden" name="social_links_present" value="1">
                <p style="margin-top:0;margin-bottom:14px;color:var(--text-muted);font-size:0.92rem;">
                    {{ __('cms.settings.social_help') }}
                </p>

                @php
                    // The form came back (someone else saved, for example): show the rows it had, even when that is none.
                    $socialRows = old('social_links_present') ? array_values((array) old('social_links', [])) : ($socialLinks ?? []);
                    if (empty($socialRows)) {
                        $socialRows = [['url' => '', 'label' => '']];
                    }
                @endphp

                <div id="social-links-list" class="social-repeater-list">
                    @foreach($socialRows as $idx => $row)
                        <div class="social-repeater-row" data-social-row>
                            <div class="social-repeater-url">
                                <label class="form-label" style="font-size:13px;">{{ __('cms.settings.social_url_label') }}</label>
                                <input
                                    type="url"
                                    name="social_links[{{ $idx }}][url]"
                                    value="{{ $row['url'] ?? '' }}"
                                    class="form-control"
                                    placeholder="https://instagram.com/yourbrand"
                                    data-social-url
                                >
                            </div>
                            <div class="social-repeater-name">
                                <label class="form-label" style="font-size:13px;">{{ __('cms.settings.social_name_label') }}</label>
                                <input
                                    type="text"
                                    name="social_links[{{ $idx }}][label]"
                                    value="{{ $row['label'] ?? '' }}"
                                    class="form-control"
                                    placeholder="{{ __('cms.settings.social_name_placeholder') }}"
                                    data-social-label
                                    data-user-edited="{{ !empty($row['label']) ? '1' : '0' }}"
                                >
                            </div>
                            <div class="social-repeater-remove">
                                <button type="button" class="btn btn-danger-outline btn-sm" data-remove-social title="{{ __('cms.common.delete') }}">&times;</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <button type="button" id="add-social-row-btn" class="btn btn-secondary btn-sm" style="margin-top:10px;">
                    + {{ __('cms.settings.social_add_btn') }}
                </button>
            </div>
        </div>

        <div class="card" id="seo-section" data-jump="{{ __('cms.jump.seo') }}">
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

        <div class="card" id="shop-settings" data-jump="{{ __('cms.jump.shop') }}">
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
                        <label class="form-label" for="shop_low_stock">{{ __('cms.shop.low_stock_label') }}</label>
                        <input id="shop_low_stock" type="number" name="shop_low_stock" value="{{ old('shop_low_stock', $settings['shop_low_stock'] ?? \App\Models\Product::LOW_STOCK_DEFAULT) }}" class="form-control" min="0" max="9999" step="1">
                        <span class="form-help">{{ __('cms.shop.low_stock_help') }}</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="shop_hold_hours">{{ __('cms.shop.hold_hours_label') }}</label>
                        <input id="shop_hold_hours" type="number" name="shop_hold_hours" value="{{ old('shop_hold_hours', $settings['shop_hold_hours'] ?? \App\Models\Order::HOLD_HOURS_DEFAULT) }}" class="form-control" min="0" max="720" step="1">
                        <span class="form-help">{{ __('cms.shop.hold_hours_help') }}</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">{{ __('cms.orders.payment') }}</label>
                        <div style="display:flex;flex-direction:column;gap:8px;padding-top:6px;">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="shop_enable_whatsapp" value="1" {{ cms_ticked('shop_enable_whatsapp', ($settings['shop_enable_whatsapp'] ?? '1') !== '0', 'shop_settings_present') ? 'checked' : '' }}>
                                <span>{{ __('cms.shop.enable_whatsapp') }}</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="shop_enable_duitnow" value="1" {{ cms_ticked('shop_enable_duitnow', \App\Support\Payments\PaymentManager::duitnowTicked(), 'shop_settings_present') ? 'checked' : '' }}>
                                <span>{{ __('cms.shop.enable_duitnow') }}</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label" for="shop_bank_name">{{ __('cms.shop.bank_name') }}</label>
                        <input id="shop_bank_name" type="text" name="shop_bank_name" value="{{ old('shop_bank_name', $settings['shop_bank_name'] ?? '') }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => 'Maybank / CIMB']) }}">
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
                    @php
                        $qrVal = old('shop_duitnow_qr', $settings['shop_duitnow_qr'] ?? '');
                    @endphp
                    <input type="hidden" name="shop_duitnow_qr" value="{{ $qrVal }}">
                    <div class="image-field-preview" data-image-preview style="max-width:200px;" {{ $qrVal ? '' : 'hidden' }}>
                        <img src="{{ $qrVal ? \App\Support\Cms::resolvePublicUrl($qrVal) : '' }}" alt="{{ __('cms.settings.qr_preview_alt') }}">
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-secondary btn-sm" data-choose-image>{{ __('cms.common.choose_image') }}</button>
                        <button type="button" class="btn btn-danger-outline btn-sm" data-remove-image {{ $qrVal ? '' : 'hidden' }}>{{ __('cms.common.remove_image') }}</button>
                    </div>
                </div>
            </div>
        </div>

        @if(auth()->user()->isSuperAdmin())
            <div class="card" id="modules-section" data-jump="{{ __('cms.jump.modules') }}">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.modules.section_title') }}</h2>
                    <span class="badge badge-neutral">Super Admin</span>
                </div>
                <div class="card-body">
                    <input type="hidden" name="modules_settings_present" value="1">
                    <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.modules.section_help') }}</p>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
                        <label style="display:flex;align-items:flex-start;gap:10px;border:1px solid var(--border);border-radius:12px;padding:14px;cursor:pointer;background:#fff;">
                            <input type="checkbox" name="module_shop" value="1" {{ cms_ticked('module_shop', $modules['shop'], 'modules_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{!! cms_icon('bag', 15) !!} {{ __('cms.modules.shop_label') }}</strong><br>
                                <span style="font-size:0.84rem;color:var(--text-muted);">{{ __('cms.modules.shop_desc') }}</span>
                            </span>
                        </label>
                        <label style="display:flex;align-items:flex-start;gap:10px;border:1px solid var(--border);border-radius:12px;padding:14px;cursor:pointer;background:#fff;">
                            <input type="checkbox" name="module_gallery" value="1" {{ cms_ticked('module_gallery', $modules['gallery'], 'modules_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{!! cms_icon('image', 15) !!} {{ __('cms.modules.gallery_label') }}</strong><br>
                                <span style="font-size:0.84rem;color:var(--text-muted);">{{ __('cms.modules.gallery_desc') }}</span>
                            </span>
                        </label>
                        <label style="display:flex;align-items:flex-start;gap:10px;border:1px solid var(--border);border-radius:12px;padding:14px;cursor:pointer;background:#fff;">
                            <input type="checkbox" name="module_bio_links" value="1" {{ cms_ticked('module_bio_links', $modules['bio_links'], 'modules_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{!! cms_icon('link', 15) !!} {{ __('cms.modules.bio_links_label') }}</strong><br>
                                <span style="font-size:0.84rem;color:var(--text-muted);">{{ __('cms.modules.bio_links_desc') }}</span>
                            </span>
                        </label>
                        <label style="display:flex;align-items:flex-start;gap:10px;border:1px solid var(--border);border-radius:12px;padding:14px;cursor:pointer;background:#fff;">
                            <input type="checkbox" name="module_blog" value="1" {{ cms_ticked('module_blog', $modules['blog'], 'modules_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{!! cms_icon('news', 15) !!} {{ __('cms.modules.blog_label') }}</strong><br>
                                <span style="font-size:0.84rem;color:var(--text-muted);">{{ __('cms.modules.blog_desc') }}</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="card" id="notifications-section" data-jump="{{ __('cms.jump.alerts') }}">
                <div class="card-header">
                    <h2 class="card-title">{!! cms_icon('bell', 17) !!} {{ __('cms.notifications.section_title') }}</h2>
                    <span class="badge badge-neutral">Super Admin</span>
                </div>
                <div class="card-body">
                    <input type="hidden" name="notifications_settings_present" value="1">
                    <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.notifications.section_help') }}</p>

                    {{-- Event Triggers --}}
                    <div class="form-group">
                        <label class="form-label">{{ __('cms.notifications.triggers_label') }}</label>
                        <div style="display:flex;flex-wrap:wrap;gap:18px;padding-top:4px;">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="notify_on_contact" value="1" {{ cms_ticked('notify_on_contact', $notifications['notify_on_contact'], 'notifications_settings_present') ? 'checked' : '' }} style="width:18px;height:18px;">
                                <span>{{ __('cms.notifications.on_contact') }}</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="notify_on_order" value="1" {{ cms_ticked('notify_on_order', $notifications['notify_on_order'], 'notifications_settings_present') ? 'checked' : '' }} style="width:18px;height:18px;">
                                <span>{{ __('cms.notifications.on_order') }}</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="notify_on_update" value="1" {{ cms_ticked('notify_on_update', $notifications['notify_on_update'], 'notifications_settings_present') ? 'checked' : '' }} style="width:18px;height:18px;flex-shrink:0;">
                                <span>{{ __('cms.notifications.on_update') }}</span>
                            </label>
                        </div>
                    </div>

                    {{-- Email Notification Box --}}
                    <div style="border:1px solid var(--border);border-radius:12px;padding:16px;margin-bottom:16px;background:#fff;">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;">
                            <strong style="display:inline-flex;align-items:center;gap:6px;">{!! cms_icon('mail', 16) !!} {{ __('cms.notifications.email_heading') }}</strong>
                            <button type="submit" form="mudah-test-email-form" class="btn btn-secondary btn-sm">
                                {!! cms_icon('send', 14) !!} {{ __('cms.notifications.test_email_btn') }}
                            </button>
                        </div>

                        @php
                            $emailMode = old('notify_email_mode', $notifications['email_mode']);
                        @endphp

                        @if($notifications['email_mode'] !== 'off' && ! \App\Support\NotificationService::passwordResetAvailable())
                            <div class="alert alert-warning">{{ __('cms.notifications.reset_needs_site_address', ['line' => 'APP_URL='.url('/')]) }}</div>
                        @endif

                        <div class="form-grid">
                            <div class="form-group">
                                <label class="form-label" for="notify_email_mode">{{ __('cms.notifications.email_mode') }}</label>
                                <select id="notify_email_mode" name="notify_email_mode" class="form-select">
                                    <option value="off" {{ $emailMode === 'off' ? 'selected' : '' }}>{{ __('cms.notifications.mode_off') }}</option>
                                    <option value="cpanel" {{ $emailMode === 'cpanel' ? 'selected' : '' }}>{{ __('cms.notifications.mode_cpanel') }}</option>
                                    <option value="smtp" {{ $emailMode === 'smtp' ? 'selected' : '' }}>{{ __('cms.notifications.mode_smtp') }}</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="notify_email_to">{{ __('cms.notifications.email_to') }}</label>
                                <input id="notify_email_to" type="text" name="notify_email_to" value="{{ old('notify_email_to', $notifications['email_to']) }}" class="form-control" placeholder="owner@yourdomain.com">
                                <span class="form-help">{{ __('cms.notifications.email_to_help') }}</span>
                            </div>
                        </div>

                        <div id="notify-email-common-fields" style="{{ $emailMode === 'off' ? 'display:none;' : '' }}">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label" for="notify_email_from">{{ __('cms.notifications.email_from') }}</label>
                                    <input id="notify_email_from" type="email" name="notify_email_from" value="{{ old('notify_email_from', $notifications['email_from']) }}" class="form-control" placeholder="noreply@yourdomain.com">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="notify_email_from_name">{{ __('cms.notifications.email_from_name') }}</label>
                                    <input id="notify_email_from_name" type="text" name="notify_email_from_name" value="{{ old('notify_email_from_name', $notifications['email_from_name']) }}" class="form-control" placeholder="{{ $settings['site_title'] ?? 'Mudah CMS' }}">
                                </div>
                            </div>
                        </div>

                        <div id="notify-smtp-fields" style="{{ $emailMode === 'smtp' ? '' : 'display:none;' }};margin-top:8px;padding-top:12px;border-top:1px dashed var(--border);">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label" for="notify_smtp_host">{{ __('cms.notifications.smtp_host') }}</label>
                                    <input id="notify_smtp_host" type="text" name="notify_smtp_host" value="{{ old('notify_smtp_host', $notifications['smtp_host']) }}" class="form-control" placeholder="mail.yourdomain.com / smtp.gmail.com">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="notify_smtp_port">{{ __('cms.notifications.smtp_port') }}</label>
                                    <input id="notify_smtp_port" type="number" name="notify_smtp_port" value="{{ old('notify_smtp_port', $notifications['smtp_port']) }}" class="form-control" placeholder="465">
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="notify_smtp_encryption">{{ __('cms.notifications.smtp_encryption') }}</label>
                                    @php $smtpEnc = old('notify_smtp_encryption', $notifications['smtp_encryption']); @endphp
                                    <select id="notify_smtp_encryption" name="notify_smtp_encryption" class="form-select">
                                        <option value="ssl" {{ $smtpEnc === 'ssl' ? 'selected' : '' }}>SSL (Port 465)</option>
                                        <option value="tls" {{ $smtpEnc === 'tls' ? 'selected' : '' }}>TLS / STARTTLS (Port 587)</option>
                                        <option value="none" {{ $smtpEnc === '' || $smtpEnc === 'none' ? 'selected' : '' }}>{{ __('cms.settings.smtp_enc_none') }}</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="notify_smtp_username">{{ __('cms.notifications.smtp_username') }}</label>
                                    <input id="notify_smtp_username" type="text" name="notify_smtp_username" value="{{ old('notify_smtp_username', $notifications['smtp_username']) }}" class="form-control" autocomplete="off" placeholder="noreply@yourdomain.com">
                                </div>
                            </div>
                            <div class="form-group" style="margin-bottom:0;">
                                <label class="form-label" for="notify_smtp_password">{{ __('cms.notifications.smtp_password') }}</label>
                                <input id="notify_smtp_password" type="password" name="notify_smtp_password" class="form-control" autocomplete="new-password" placeholder="{{ $notifications['has_smtp_password'] ? '•••••••• ('.__('cms.notifications.smtp_password_saved').')' : '' }}">
                                @if($notifications['has_smtp_password'])
                                    <label style="display:inline-flex;align-items:center;gap:6px;margin-top:8px;color:#b91c1c;font-size:0.86rem;cursor:pointer;">
                                        <input type="checkbox" name="notify_clear_smtp_password" value="1">
                                        <span>{{ __('cms.notifications.clear_smtp_password') }}</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Telegram Bot Instant Alert Box --}}
                    <div style="border:1px solid var(--border);border-radius:12px;padding:16px;background:#fff;">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;">
                            <strong style="display:inline-flex;align-items:center;gap:6px;">{!! cms_icon('send', 16) !!} {{ __('cms.notifications.telegram_heading') }}</strong>
                            <button type="submit" form="mudah-test-telegram-form" class="btn btn-secondary btn-sm">
                                {!! cms_icon('send', 14) !!} {{ __('cms.notifications.test_telegram_btn') }}
                            </button>
                        </div>

                        <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px;cursor:pointer;font-weight:600;">
                            <input type="checkbox" name="notify_telegram_enabled" value="1" {{ cms_ticked('notify_telegram_enabled', $notifications['telegram_enabled'], 'notifications_settings_present') ? 'checked' : '' }} style="width:18px;height:18px;">
                            <span>{{ __('cms.notifications.telegram_enable') }}</span>
                        </label>

                        @if($notifications['telegram_enabled'] && $notifications['has_telegram_token'] && $notifications['telegram_chat_id'] !== '')
                            <p id="telegram-current" style="margin:0 0 12px;">{!! cms_icon('bell', 15) !!} {{ __('cms.notifications.connected_to', ['id' => $notifications['telegram_chat_id']]) }}</p>
                        @endif

                        <ol style="margin:0 0 14px;padding-left:20px;line-height:1.7;">
                            <li>{!! __('cms.notifications.telegram_step1', ['botfather' => '<a href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer">@BotFather</a>']) !!}</li>
                            <li>{{ __('cms.notifications.telegram_step2') }}</li>
                            <li>{{ __('cms.notifications.telegram_step3') }}</li>
                        </ol>

                        <div class="form-group">
                            <label class="form-label" for="notify_telegram_token">{{ __('cms.notifications.telegram_token') }}</label>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;">
                                <input id="notify_telegram_token" type="password" name="notify_telegram_token" class="form-control" style="flex:1 1 220px;min-width:0;" autocomplete="new-password" placeholder="{{ $notifications['has_telegram_token'] ? '•••••••• ('.__('cms.notifications.telegram_token_saved').')' : '123456789:ABCdef...' }}">
                                <button type="button" id="telegram-connect-btn" class="btn btn-primary" data-connect-url="{{ route('admin.settings.telegram.connect') }}" data-check-url="{{ route('admin.settings.telegram.check') }}">{{ __('cms.notifications.connect_btn') }}</button>
                            </div>
                            @if($notifications['has_telegram_token'])
                                <label style="display:inline-flex;align-items:center;gap:6px;margin-top:8px;color:#b91c1c;font-size:0.86rem;cursor:pointer;">
                                    <input type="checkbox" name="notify_clear_telegram_token" value="1">
                                    <span>{{ __('cms.notifications.clear_telegram_token') }}</span>
                                </label>
                            @endif
                        </div>

                        <div id="telegram-open" hidden style="margin-bottom:12px;">
                            <a id="telegram-open-link" class="btn btn-primary" target="_blank" rel="noopener noreferrer"></a>
                            <p style="margin:12px 0 4px;font-size:0.86rem;color:var(--text-muted);">{{ __('cms.notifications.connect_other') }}</p>
                            <code id="telegram-command" style="display:inline-block;overflow-wrap:anywhere;user-select:all;font-size:1rem;"></code>
                        </div>
                        <p id="telegram-status" role="status" style="margin:0 0 12px;font-weight:600;"></p>

                        <details @if($errors->has('notify_telegram_chat_id')) open @endif>
                            <summary style="cursor:pointer;font-size:0.9rem;font-weight:700;color:var(--primary);">{{ __('cms.notifications.telegram_manual') }}</summary>
                            <div class="form-group" style="margin:10px 0 0;">
                                <label class="form-label" for="notify_telegram_chat_id">{{ __('cms.notifications.telegram_chat_id') }}</label>
                                <input id="notify_telegram_chat_id" type="text" name="notify_telegram_chat_id" value="{{ old('notify_telegram_chat_id', $notifications['telegram_chat_id']) }}" class="form-control" placeholder="{{ __('cms.common.eg', ['example' => '123456789, -1001234567890']) }}">
                                <span class="form-help">{{ __('cms.notifications.telegram_manual_help') }}</span>
                            </div>
                        </details>
                    </div>

                    <p style="margin:10px 0 0;font-size:0.84rem;color:var(--text-muted);">{{ __('cms.notifications.save_before_test') }}</p>
                </div>
            </div>

            <div class="card" id="security-section" data-jump="{{ __('cms.jump.security') }}">
                <div class="card-header">
                    <h2 class="card-title">{!! cms_icon('shield', 17) !!} {{ __('cms.security.settings_title') }}</h2>
                    <span class="badge badge-neutral">Super Admin</span>
                </div>
                <div class="card-body">
                    <input type="hidden" name="security_settings_present" value="1">
                    <p style="margin-top:0;color:var(--text-muted);">{{ __('cms.security.settings_help') }}</p>

                    <div class="form-group">
                        <label class="form-label" for="security_admin_path">{{ __('cms.security.admin_path_label') }}</label>
                        <div style="display:flex;align-items:center;gap:8px;max-width:460px;">
                            <span style="color:var(--text-muted);font-family:monospace;font-size:0.9rem;">{{ rtrim(url('/'), '/') }}/</span>
                            <input id="security_admin_path" type="text" name="security_admin_path" value="{{ old('security_admin_path', $security['admin_path']) }}" class="form-control" placeholder="admin" {{ $security['admin_path_env_locked'] ? 'readonly' : '' }} style="font-family:monospace;">
                        </div>
                        <span class="form-help">
                            @if($security['admin_path_env_locked'])
                                {{ __('cms.security.admin_path_env_locked') }}
                            @else
                                {{ __('cms.security.admin_path_help') }}
                            @endif
                        </span>
                    </div>

                    <div style="display:grid;gap:10px;">
                        <label style="display:flex;align-items:flex-start;gap:10px;border:1px solid var(--border);border-radius:10px;padding:12px;cursor:pointer;background:#fff;">
                            <input type="checkbox" name="security_require_2fa" value="1" {{ cms_ticked('security_require_2fa', $security['require_2fa'], 'security_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{{ __('cms.security.require_2fa_label') }}</strong><br>
                                <span style="font-size:0.85rem;color:var(--text-muted);">{{ __('cms.security.require_2fa_help') }}</span>
                            </span>
                        </label>

                        <label style="display:flex;align-items:flex-start;gap:10px;border:1px solid var(--border);border-radius:10px;padding:12px;cursor:pointer;background:#fff;">
                            <input type="checkbox" name="security_alert_bruteforce" value="1" {{ cms_ticked('security_alert_bruteforce', $security['alert_bruteforce'], 'security_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{{ __('cms.security.alert_bruteforce_label') }}</strong><br>
                                <span style="font-size:0.85rem;color:var(--text-muted);">{{ __('cms.security.alert_bruteforce_help') }}</span>
                            </span>
                        </label>
                    </div>

                    <div class="form-group" style="margin-top:16px;">
                        <label class="form-label" for="form_retention_months">{{ __('cms.security.form_retention_label') }}</label>
                        <select id="form_retention_months" name="form_retention_months" class="form-control" style="max-width:260px;">
                            @foreach(\App\Models\FormSubmission::RETENTION_CHOICES as $months)
                                <option value="{{ $months }}" {{ (string) old('form_retention_months', $security['form_retention_months']) === $months ? 'selected' : '' }}>
                                    {{ $months === '0' ? __('cms.security.form_retention_never') : __('cms.security.form_retention_months', ['months' => $months]) }}
                                </option>
                            @endforeach
                        </select>
                        <span class="form-help">{{ __('cms.security.form_retention_help') }}</span>
                    </div>
                </div>
            </div>

            <div class="card" id="technical-section" data-jump="{{ __('cms.jump.technical') }}">
                <div class="card-header">
                    <h2 class="card-title">{{ __('cms.settings.section_technical') }}</h2>
                </div>
                <div class="card-body">
                    <input type="hidden" name="technical_settings_present" value="1">
                    <div class="form-grid">
                        <div class="form-group">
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

                        <div class="form-group">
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

                    <div class="form-group">
                        <label class="form-label" for="client_brand_name">{{ __('cms.settings.client_brand_label') }}</label>
                        <input id="client_brand_name" type="text" name="client_brand_name" value="{{ old('client_brand_name', $settings['client_brand_name'] ?? '') }}" class="form-control" maxlength="80" placeholder="{{ __('cms.settings.client_brand_placeholder') }}">
                        <span class="form-help">{{ __('cms.settings.client_brand_help') }}</span>
                    </div>

                    <div style="padding:14px;border:1px solid var(--border-soft);border-radius:10px;background:var(--surface-subtle);">
                        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
                            <input type="checkbox" name="lock_section_structure" value="1" {{ cms_ticked('lock_section_structure', ($settings['lock_section_structure'] ?? '0') === '1', 'technical_settings_present') ? 'checked' : '' }} style="margin-top:3px;width:18px;height:18px;">
                            <span>
                                <strong>{!! cms_icon('lock', 15) !!} {{ __('cms.settings.lock_structure_label') }}</strong><br>
                                <span style="font-size:0.86rem;color:var(--text-muted);">{{ __('cms.settings.lock_structure_help') }}</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>
        @endif

        <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
    </form>

    @if(auth()->user()->isSuperAdmin())
        <form id="mudah-test-email-form" method="POST" action="{{ route('admin.settings.test-email') }}" style="display:none;">@csrf</form>
        <form id="mudah-test-telegram-form" method="POST" action="{{ route('admin.settings.test-telegram') }}" style="display:none;">@csrf</form>
        <script nonce="{{ cms_csp_nonce() }}">
            (function () {
                const btn = document.getElementById('telegram-connect-btn');
                if (!btn) return;
                const form = btn.form;
                const token = form.elements.notify_telegram_token;
                const openBox = document.getElementById('telegram-open');
                const status = document.getElementById('telegram-status');
                let run = 0; // Goes up with each click, so an answer to an older click is ignored.
                let timer = null;
                let asking = false;
                let botName = '';

                const ask = async function (url, fields) {
                    let data = {};
                    let res = null;
                    try {
                        const body = new FormData();
                        Object.keys(fields).forEach((name) => body.append(name, fields[name]));
                        res = await fetch(url, { method: 'POST', body: body, signal: AbortSignal.timeout(30000), headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value } });
                        data = await res.json();
                    } catch (_) { /* no connection, or not our answer: handled below */ }
                    const signedOut = res && (res.status === 401 || res.status === 419);
                    return { ok: !!(res && res.ok), retry: !res || res.status === 429 || res.status >= 500, data: data, message: signedOut ? @json(__('cms.notifications.connect_signed_out')) : res && res.status === 422 && data.message ? data.message : @json(__('cms.notifications.connect_failed')) };
                };
                const stop = function (message) {
                    run++;
                    clearTimeout(timer);
                    openBox.hidden = true;
                    btn.disabled = false;
                    status.textContent = message;
                };
                const check = async function (mine) {
                    if (mine !== run) return;
                    clearTimeout(timer);
                    if (asking) {
                        timer = setTimeout(() => check(mine), 1000);
                        return;
                    }
                    asking = true;
                    const answer = await ask(btn.dataset.checkUrl, { edit_version: form.elements.edit_version.value });
                    asking = false;
                    if (mine !== run) return;
                    if (answer.ok && answer.data.connected) {
                        const current = document.getElementById('telegram-current');
                        if (current) current.remove();
                        form.dispatchEvent(new CustomEvent('mudah:saved-part', { detail: {
                            names: ['edit_version', 'notify_telegram_token', 'notify_clear_telegram_token', 'notify_telegram_enabled', 'notify_telegram_chat_id'],
                            apply: function () {
                                token.value = '';
                                token.placeholder = @json('•••••••• ('.__('cms.notifications.telegram_token_saved').')');
                                if (form.elements.notify_clear_telegram_token) form.elements.notify_clear_telegram_token.checked = false;
                                form.elements.notify_telegram_enabled.checked = true;
                                form.elements.notify_telegram_chat_id.value = answer.data.chat_id;
                                if (answer.data.edit_version) form.elements.edit_version.value = answer.data.edit_version;
                            },
                        } }));
                        stop(answer.data.message);
                    } else if (answer.ok || answer.retry) {
                        const hint = @json(__('cms.notifications.connect_no_code')).replace(':bot', () => botName);
                        if (answer.data.other_message && status.textContent !== hint) status.textContent = hint;
                        timer = setTimeout(() => check(mine), 3000);
                    } else {
                        stop(answer.message);
                    }
                };

                btn.addEventListener('click', async function () {
                    stop(@json(__('cms.notifications.connect_checking')));
                    const mine = run;
                    btn.disabled = true;
                    const answer = await ask(btn.dataset.connectUrl, { token: token.value });
                    if (mine !== run) return;
                    if (!answer.ok) {
                        stop(answer.message);
                        return;
                    }
                    botName = answer.data.bot;
                    const link = document.getElementById('telegram-open-link');
                    link.href = answer.data.url;
                    link.textContent = @json(__('cms.notifications.connect_open')).replace(':bot', () => botName);
                    document.getElementById('telegram-command').textContent = answer.data.command;
                    openBox.hidden = false;
                    btn.disabled = false;
                    status.textContent = @json(__('cms.notifications.connect_waiting'));
                    timer = setTimeout(() => check(mine), 3000);
                });
                // It keeps asking while Telegram is in front. Phones may pause it, so it also asks on coming back.
                document.addEventListener('visibilitychange', function () {
                    if (document.hidden || openBox.hidden) return;
                    clearTimeout(timer);
                    timer = setTimeout(() => check(run), 300);
                });
            })();
            (function () {
                const modeSelect = document.getElementById('notify_email_mode');
                const commonBox = document.getElementById('notify-email-common-fields');
                const smtpBox = document.getElementById('notify-smtp-fields');
                if (!modeSelect || !commonBox || !smtpBox) return;
                const sync = function () {
                    const v = modeSelect.value;
                    commonBox.style.display = v === 'off' ? 'none' : '';
                    smtpBox.style.display = v === 'smtp' ? '' : 'none';
                };
                modeSelect.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endif

    <script nonce="{{ cms_csp_nonce() }}">
        (function () {
            const list = document.getElementById('social-links-list');
            const addBtn = document.getElementById('add-social-row-btn');
            if (!list || !addBtn) return;

            const platformMap = {
                'facebook.com': 'Facebook', 'fb.com': 'Facebook', 'fb.me': 'Facebook',
                'instagram.com': 'Instagram', 'instagr.am': 'Instagram',
                'tiktok.com': 'TikTok',
                'youtube.com': 'YouTube', 'youtu.be': 'YouTube',
                'linkedin.com': 'LinkedIn',
                'x.com': 'X', 'twitter.com': 'Twitter / X',
                'threads.net': 'Threads', 'threads.com': 'Threads',
                't.me': 'Telegram', 'telegram.me': 'Telegram', 'telegram.org': 'Telegram',
                'wa.me': 'WhatsApp', 'whatsapp.com': 'WhatsApp',
                'github.com': 'GitHub',
                'shopee.com.my': 'Shopee', 'shopee.com': 'Shopee', 'shp.ee': 'Shopee',
                'lazada.com.my': 'Lazada', 'lazada.com': 'Lazada',
                'pinterest.com': 'Pinterest',
                'behance.net': 'Behance', 'dribbble.com': 'Dribbble',
                'medium.com': 'Medium', 'spotify.com': 'Spotify',
                'discord.gg': 'Discord', 'discord.com': 'Discord',
                'twitch.tv': 'Twitch', 'snapchat.com': 'Snapchat'
            };

            function detectPlatform(rawUrl) {
                const trimmed = (rawUrl || '').trim();
                if (!trimmed) return '';
                try {
                    const normalized = /^https?:\/\//i.test(trimmed) ? trimmed : 'https://' + trimmed;
                    let host = new URL(normalized).hostname.toLowerCase().replace(/^www\./, '');
                    for (const [domain, name] of Object.entries(platformMap)) {
                        if (host === domain || host.endsWith('.' + domain)) {
                            return name;
                        }
                    }
                    const base = host.split('.')[0] || '';
                    return base ? base.charAt(0).toUpperCase() + base.slice(1) : '';
                } catch (e) {
                    return '';
                }
            }

            function bindRow(row) {
                const urlInput = row.querySelector('[data-social-url]');
                const labelInput = row.querySelector('[data-social-label]');
                const removeBtn = row.querySelector('[data-remove-social]');

                if (labelInput) {
                    labelInput.addEventListener('input', function () {
                        labelInput.dataset.userEdited = labelInput.value.trim() !== '' ? '1' : '0';
                    });
                }

                if (urlInput && labelInput) {
                    urlInput.addEventListener('input', function () {
                        if (labelInput.dataset.userEdited !== '1' || labelInput.value.trim() === '') {
                            const detected = detectPlatform(urlInput.value);
                            if (detected) {
                                labelInput.value = detected;
                                labelInput.dataset.userEdited = '0';
                            }
                        }
                    });
                }

                if (removeBtn) {
                    removeBtn.addEventListener('click', function () {
                        const rows = list.querySelectorAll('[data-social-row]');
                        if (rows.length <= 1) {
                            if (urlInput) urlInput.value = '';
                            if (labelInput) {
                                labelInput.value = '';
                                labelInput.dataset.userEdited = '0';
                            }
                            return;
                        }
                        row.remove();
                    });
                }
            }

            list.querySelectorAll('[data-social-row]').forEach(bindRow);

            let nextIndex = list.querySelectorAll('[data-social-row]').length;
            const urlLabelText = @json(__('cms.settings.social_url_label'));
            const nameLabelText = @json(__('cms.settings.social_name_label'));
            const namePlaceholder = @json(__('cms.settings.social_name_placeholder'));
            const deleteTitle = @json(__('cms.common.delete'));

            addBtn.addEventListener('click', function () {
                const idx = nextIndex++;
                const row = document.createElement('div');
                row.className = 'social-repeater-row';
                row.setAttribute('data-social-row', '');
                row.innerHTML =
                    '<div class="social-repeater-url">' +
                        '<label class="form-label" style="font-size:13px;"></label>' +
                        '<input type="url" name="social_links[' + idx + '][url]" class="form-control" placeholder="https://threads.net/@yourbrand" data-social-url>' +
                    '</div>' +
                    '<div class="social-repeater-name">' +
                        '<label class="form-label" style="font-size:13px;"></label>' +
                        '<input type="text" name="social_links[' + idx + '][label]" class="form-control" data-social-label data-user-edited="0">' +
                    '</div>' +
                    '<div class="social-repeater-remove">' +
                        '<button type="button" class="btn btn-danger-outline btn-sm" data-remove-social>&times;</button>' +
                    '</div>';
                row.querySelector('.social-repeater-url label').textContent = urlLabelText;
                row.querySelector('.social-repeater-name label').textContent = nameLabelText;
                row.querySelector('[data-social-label]').placeholder = namePlaceholder;
                row.querySelector('[data-remove-social]').title = deleteTitle;
                list.appendChild(row);
                bindRow(row);
                row.querySelector('[data-social-url]').focus();
            });
        })();
    </script>
@endsection
