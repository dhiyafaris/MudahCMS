<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Cms;
use App\Support\SiteMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * First-Run Web Setup Wizard (/install) for zero-terminal cPanel & shared hosting installs.
 * Automatically prepares SQLite/migrations, rotates a unique APP_KEY on Release ZIP installs,
 * and permanently locks itself (404) as soon as setup_completed = 1.
 */
class InstallController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $this->ensureDatabaseReady();

        if (SiteMode::isSetupCompleted()) {
            abort(404);
        }

        // For pre-packaged GitHub Release ZIPs, rotate a unique per-site APP_KEY & APP_URL on first visit
        if ($this->rotatePendingReleaseEnv($request)) {
            return redirect()->route('install.show', $request->query());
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
        $this->ensureDatabaseReady();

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

        $this->syncAppUrlInEnv($request);

        Auth::login($admin);
        $request->session()->regenerate();

        App::setLocale($validated['site_locale']);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', __('cms.install.completed'));
    }

    /**
     * Auto-create database/database.sqlite and run migrations if a fresh cPanel install
     * has not been migrated yet.
     */
    private function ensureDatabaseReady(): void
    {
        try {
            if (config('database.default') === 'sqlite') {
                $dbPath = (string) config('database.connections.sqlite.database', '');
                if ($dbPath !== '' && $dbPath !== ':memory:' && ! File::isFile($dbPath)) {
                    File::ensureDirectoryExists(dirname($dbPath));
                    File::put($dbPath, '');
                }
            }

            if (! Schema::hasTable('settings') || ! Schema::hasTable('users')) {
                Artisan::call('migrate', ['--force' => true]);
            }
        } catch (Throwable) {
            // Surface naturally if filesystem permissions block SQLite creation
        }
    }

    /**
     * Generate a unique per-site APP_KEY on first visit when installed from a pre-built Release ZIP.
     */
    private function rotatePendingReleaseEnv(Request $request): bool
    {
        if (app()->runningUnitTests()) {
            return false;
        }

        $envPath = base_path('.env');
        if (! File::isFile($envPath) || ! is_writable($envPath)) {
            return false;
        }

        $contents = (string) File::get($envPath);
        if (! preg_match('/^MUDAH_FRESH_KEY_PENDING=true\s*$/m', $contents)) {
            return false;
        }

        $newKey = 'base64:'.base64_encode(random_bytes(32));
        $appUrl = rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/');

        $contents = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$newKey, $contents) ?? $contents;
        $contents = preg_replace('/^APP_URL=.*$/m', 'APP_URL='.$appUrl, $contents) ?? $contents;
        $contents = preg_replace('/^MUDAH_FRESH_KEY_PENDING=.*\r?\n?/m', '', $contents) ?? $contents;

        File::put($envPath, $contents);

        return true;
    }

    private function syncAppUrlInEnv(Request $request): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $envPath = base_path('.env');
        if (! File::isFile($envPath) || ! is_writable($envPath)) {
            return;
        }

        $contents = (string) File::get($envPath);
        $appUrl = rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/');
        if (preg_match('/^APP_URL=(http:\/\/localhost|https:\/\/yourdomain\.com)\s*$/m', $contents)) {
            $updated = preg_replace('/^APP_URL=.*$/m', 'APP_URL='.$appUrl, $contents);
            if (is_string($updated)) {
                File::put($envPath, $updated);
            }
        }
    }
}
