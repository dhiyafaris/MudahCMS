<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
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
            'themes' => Cms::availableThemes(),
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

            'social_facebook' => ['nullable', 'url', 'max:255'],
            'social_instagram' => ['nullable', 'url', 'max:255'],
            'social_tiktok' => ['nullable', 'url', 'max:255'],
            'social_youtube' => ['nullable', 'url', 'max:255'],
            'social_linkedin' => ['nullable', 'url', 'max:255'],

            'default_meta_title' => ['nullable', 'string', 'max:255'],
            'default_meta_description' => ['nullable', 'string', 'max:500'],
        ];

        if ($isSuperAdmin) {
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
            'active_theme' => 'technical',
            'site_locale' => 'technical',
        ];

        foreach ($validated as $key => $value) {
            if ($key === 'site_logo') {
                $value = HtmlSanitizer::sanitizeImageUrl($value ?? '');
            }

            Cms::setSetting($key, $value ?? '', $groupMap[$key] ?? 'general');
        }

        Cms::flushMemoryCache();

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', __('cms.settings.updated'));
    }
}
