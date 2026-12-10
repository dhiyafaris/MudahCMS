<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Cms;
use App\Support\SiteMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * First-Run Web Setup Wizard (/install) for cPanel & shared hosting users.
 * Automatically locks (404) as soon as setup_completed = 1.
 */
class InstallController extends Controller
{
    public function show(Request $request): View
    {
        if (SiteMode::isSetupCompleted()) {
            abort(404);
        }

        $locale = (string) $request->query('lang', config('app.locale', 'en'));
        if (array_key_exists($locale, config('cms.locales', ['en' => 'English']))) {
            App::setLocale($locale);
        }

        return view('install.index', [
            'modes' => SiteMode::all(),
            'locales' => config('cms.locales', ['en' => 'English', 'ms' => 'Bahasa Melayu']),
            'selectedLocale' => app()->getLocale(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (SiteMode::isSetupCompleted()) {
            abort(404);
        }

        $localeKeys = array_keys(config('cms.locales', ['en' => 'English']));

        $validated = $request->validate([
            'site_locale' => ['required', 'string', Rule::in($localeKeys)],
            'site_mode' => ['required', 'string', Rule::in(SiteMode::keys())],
            'site_title' => ['required', 'string', 'max:120'],
            'site_tagline' => ['nullable', 'string', 'max:255'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:150'],
            'admin_password' => ['required', 'string', 'min:8', 'confirmed'],
            'load_demo' => ['nullable', 'boolean'],
        ]);

        // Save core site settings
        Cms::setSetting('site_locale', $validated['site_locale'], 'technical');
        Cms::setSetting('site_title', $validated['site_title'], 'general');
        Cms::setSetting('site_tagline', (string) ($validated['site_tagline'] ?? ''), 'general');
        Cms::setSetting('footer_text', $validated['site_title'].'. Powered by Mudah CMS.', 'general');
        Cms::setSetting('whatsapp', (string) ($validated['whatsapp'] ?? ''), 'contact');
        Cms::setSetting('email', (string) ($validated['email'] ?? $validated['admin_email']), 'contact');
        Cms::setSetting('default_meta_title', $validated['site_title'], 'seo');
        Cms::setSetting('default_meta_description', (string) ($validated['site_tagline'] ?? ''), 'seo');
        Cms::setSetting('shop_currency', 'RM', 'shop');
        Cms::setSetting('shop_enable_whatsapp', '1', 'shop');

        // Create or update Super Admin account
        $admin = User::updateOrCreate(
            ['email' => strtolower(trim($validated['admin_email']))],
            [
                'name' => $validated['admin_name'],
                'password' => $validated['admin_password'],
                'role' => User::ROLE_SUPER_ADMIN,
                'is_active' => true,
            ]
        );

        $loadDemo = $request->boolean('load_demo', true);
        SiteMode::apply($validated['site_mode'], switchTheme: true, seedDemoIfEmpty: $loadDemo);

        // Lock installer permanently
        Cms::setSetting('setup_completed', '1', 'technical');
        Cms::flushMemoryCache();

        Auth::login($admin);
        $request->session()->regenerate();

        App::setLocale($validated['site_locale']);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', __('cms.install.completed'));
    }
}
