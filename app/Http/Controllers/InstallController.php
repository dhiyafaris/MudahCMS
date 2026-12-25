<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureAppKey;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\Installer;
use App\Support\Security\PasswordPolicy;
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
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * First-Run Web Setup Wizard (/install) for zero-terminal cPanel & shared hosting installs.
 * Prepares SQLite/migrations, replaces any key shipped in an older release ZIP, and locks
 * itself (404) once setup completes: via the settings flag and a lock file in storage/.
 */
class InstallController extends Controller
{
    public function show(Request $request): View|RedirectResponse|Response
    {
        if (($missing = Installer::missingRequirements()) !== []) {
            return Installer::requirementsResponse($missing);
        }
        $this->ensureDatabaseReady();

        if (SiteMode::isSetupCompleted()) {
            abort(404);
        }

        // Older release ZIPs shipped a shared APP_KEY: replace it before anything is encrypted with it.
        if (Installer::hasPendingReleaseKey()) {
            if (! Installer::replacePendingReleaseKey()) {
                return EnsureAppKey::failureResponse();
            }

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
            // Opened as /web/public/install, the site's address is still /web.
            'suggestedUrl' => rtrim($request->getSchemeAndHttpHost().preg_replace('#/public$#', '', rtrim($request->getBasePath(), '/')), '/'),
        ]);
    }

    public function store(Request $request): RedirectResponse|Response
    {
        if (($missing = Installer::missingRequirements()) !== []) {
            return Installer::requirementsResponse($missing);
        }
        $this->ensureDatabaseReady();

        if (SiteMode::isSetupCompleted()) {
            abort(404);
        }

        if (Installer::hasPendingReleaseKey()) {
            return redirect()->route('install.show');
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
            'admin_password' => ['required', ...PasswordPolicy::rules()],
            'site_url' => ['required', 'string', 'max:255', function (string $attr, mixed $value, \Closure $fail) {
                if (Installer::normalizeSiteUrl((string) $value) === null) {
                    $fail(__('cms.install.invalid_site_url'));
                }
            }],
            'load_demo' => ['nullable', 'boolean'],
        ]);

        // Save core site settings
        Cms::setSetting('site_locale', $validated['site_locale'], 'technical');
        Cms::setSetting('site_title', $validated['site_title'], 'general');
        Cms::setSetting('site_tagline', (string) ($validated['site_tagline'] ?? ''), 'general');
        Cms::setSetting('footer_text', '© '.$validated['site_title'], 'general');
        Cms::setSetting('whatsapp', (string) ($validated['whatsapp'] ?? ''), 'contact');
        Installer::saveContactEmail((string) ($validated['email'] ?? ''), strtolower(trim($validated['admin_email'])));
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

        Installer::removeDemoAccounts($admin->id);
        // The seeder is not run on a web install: without this the contact form would be off.
        AddonManager::applyDefaultStates();

        $loadDemo = $request->boolean('load_demo', true);
        SiteMode::apply($validated['site_mode'], switchTheme: true, seedDemoIfEmpty: $loadDemo);

        // Lock installer permanently
        Cms::setSetting('setup_completed', '1', 'technical');
        Cms::flushMemoryCache();
        Installer::markInstalled();

        // The owner confirms the address in the form; the Host header alone is not trusted.
        $siteUrl = (string) Installer::normalizeSiteUrl($validated['site_url']);
        Installer::writeEnv(['APP_URL' => $siteUrl]);
        config(['app.url' => $siteUrl]);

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
}
