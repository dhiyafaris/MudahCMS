<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'settings' => Cms::allSettings(),
            'socialLinks' => Cms::socialLinks(),
            'themes' => Cms::availableThemes(),
            'modes' => SiteMode::all(),
            'currentMode' => SiteMode::current(),
            'locales' => config('cms.locales', ['en' => 'English']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $isSuperAdmin = $request->user()->isSuperAdmin();
        $themeSlugs = array_keys(Cms::availableThemes());
        $localeKeys = array_keys(config('cms.locales', ['en' => 'English']));

        $rules = [
            'site_title' => ['required', 'string', 'max:120'],
            'site_tagline' => ['nullable', 'string', 'max:255'],
            'site_logo' => ['nullable', 'string', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:255'],

            'phone' => ['nullable', 'string', 'max:50'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],

            // Dynamic Social Links (auto-detects platform name if label left blank)
            'social_links' => ['nullable', 'array', 'max:20'],
            'social_links.*.label' => ['nullable', 'string', 'max:60'],
            'social_links.*.url' => ['nullable', 'url', 'max:255'],

            // Legacy keys kept for backwards compatibility
            'social_facebook' => ['nullable', 'url', 'max:255'],
            'social_instagram' => ['nullable', 'url', 'max:255'],
            'social_tiktok' => ['nullable', 'url', 'max:255'],
            'social_youtube' => ['nullable', 'url', 'max:255'],
            'social_linkedin' => ['nullable', 'url', 'max:255'],

            'default_meta_title' => ['nullable', 'string', 'max:255'],
            'default_meta_description' => ['nullable', 'string', 'max:500'],

            // Basic E-Commerce / Shop Checkout Settings (Client/Editor & Super Admin)
            'shop_currency' => ['nullable', 'string', 'max:10'],
            'shop_enable_whatsapp' => ['nullable', 'boolean'],
            'shop_enable_duitnow' => ['nullable', 'boolean'],
            'shop_duitnow_qr' => ['nullable', 'string', 'max:500'],
            'shop_bank_name' => ['nullable', 'string', 'max:120'],
            'shop_bank_account' => ['nullable', 'string', 'max:80'],
            'shop_bank_holder' => ['nullable', 'string', 'max:140'],
        ];

        if ($isSuperAdmin) {
            $rules['site_mode'] = ['nullable', 'string', Rule::in(SiteMode::keys())];
            $rules['active_theme'] = ['required', 'string', Rule::in($themeSlugs ?: ['starter'])];
            $rules['site_locale'] = ['required', 'string', Rule::in($localeKeys)];
        }

        $validated = $request->validate($rules);

        $groupMap = [
            'site_title' => 'general',
            'site_tagline' => 'general',
            'site_logo' => 'general',
            'footer_text' => 'general',
            'phone' => 'contact',
            'whatsapp' => 'contact',
            'email' => 'contact',
            'address' => 'contact',
            'social_facebook' => 'social',
            'social_instagram' => 'social',
            'social_tiktok' => 'social',
            'social_youtube' => 'social',
            'social_linkedin' => 'social',
            'default_meta_title' => 'seo',
            'default_meta_description' => 'seo',
            'shop_currency' => 'shop',
            'shop_duitnow_qr' => 'shop',
            'shop_bank_name' => 'shop',
            'shop_bank_account' => 'shop',
            'shop_bank_holder' => 'shop',
            'active_theme' => 'technical',
            'site_locale' => 'technical',
        ];

        $previousMode = SiteMode::current();
        $requestedMode = $isSuperAdmin ? (string) ($validated['site_mode'] ?? $previousMode) : $previousMode;

        // Handle dynamic Social Media links array when present in form
        if ($request->has('social_links_present') || array_key_exists('social_links', $validated)) {
            $cleanSocials = [];
            foreach ((array) ($validated['social_links'] ?? []) as $row) {
                $url = trim((string) ($row['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $label = trim((string) ($row['label'] ?? ''));
                $cleanSocials[] = [
                    'label' => $label !== '' ? $label : Cms::detectSocialPlatform($url),
                    'url' => $url,
                ];
            }
            Cms::setSetting('social_links', json_encode($cleanSocials), 'social');
        }

        unset($validated['site_mode'], $validated['social_links'], $validated['shop_enable_whatsapp'], $validated['shop_enable_duitnow']);

        foreach ($validated as $key => $value) {
            if (in_array($key, ['site_logo', 'shop_duitnow_qr'], true)) {
                $value = HtmlSanitizer::sanitizeImageUrl($value ?? '');
            }

            if ($key === 'shop_currency') {
                $value = trim((string) $value) ?: 'RM';
            }

            Cms::setSetting($key, $value ?? '', $groupMap[$key] ?? 'general');
        }

        if ($request->has('shop_settings_present')) {
            Cms::setSetting('shop_enable_whatsapp', $request->boolean('shop_enable_whatsapp') ? '1' : '0', 'shop');
            Cms::setSetting('shop_enable_duitnow', $request->boolean('shop_enable_duitnow') ? '1' : '0', 'shop');
        }

        if ($isSuperAdmin && $request->has('technical_settings_present')) {
            Cms::setSetting('lock_section_structure', $request->boolean('lock_section_structure') ? '1' : '0', 'technical');
        }

        // Super Admin: apply website concept mode switch cleanly
        if ($isSuperAdmin && SiteMode::exists($requestedMode)) {
            $modeChanged = $requestedMode !== $previousMode;
            $syncTheme = $modeChanged && $request->boolean('sync_mode_theme', true);

            if ($modeChanged) {
                SiteMode::apply(
                    $requestedMode,
                    switchTheme: $syncTheme,
                    seedDemoIfEmpty: $request->boolean('seed_mode_demo', true),
                );
            } else {
                Cms::setSetting('site_mode', $requestedMode, 'technical');
                if (! empty($validated['active_theme'])) {
                    ThemeManager::syncAssetsToPublic($validated['active_theme']);
                }
            }
        }

        Cms::flushMemoryCache();

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', __('cms.settings.updated'));
    }
}
