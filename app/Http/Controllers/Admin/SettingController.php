<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\HtmlSanitizer;
use App\Support\NotificationService;
use App\Support\Payments\PaymentManager;
use App\Support\Security\SecurityService;
use App\Support\SettingsVersion;
use App\Support\TelegramConnect;
use App\Support\ThemeManager;
use App\Support\ThemeTemplateCheck;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class SettingController extends Controller
{
    /** Settings that decide where customers send money or orders, and where alerts go: every change is logged and alerted. */
    private const WATCHED_KEYS = [
        'payment_details_changed' => [
            'email', 'whatsapp', 'shop_enable_whatsapp', 'shop_enable_duitnow',
            'shop_duitnow_qr', 'shop_bank_name', 'shop_bank_account', 'shop_bank_holder',
        ],
        'alert_settings_changed' => [
            'notify_email_mode', 'notify_email_to', 'notify_email_from',
            'notify_smtp_host', 'notify_smtp_port', 'notify_smtp_encryption', 'notify_smtp_username', 'notify_smtp_password_enc',
            'notify_telegram_enabled', 'notify_telegram_chat_id', 'notify_telegram_token_enc',
            'notify_on_contact', 'notify_on_order', 'notify_on_update', 'security_alert_bruteforce',
        ],
    ];

    public function edit(): View
    {
        return view('admin.settings.edit', [
            'settings' => Cms::allSettings(),
            'socialLinks' => Cms::socialLinks(),
            'themes' => Cms::availableThemes(),
            'modules' => Cms::enabledModules(),
            'notifications' => NotificationService::configSummary(),
            'security' => [
                'admin_path' => SecurityService::resolveAdminPrefix(),
                'admin_path_env_locked' => trim((string) env('MUDAH_ADMIN_PATH', '')) !== '',
                'require_2fa' => SecurityService::isTwoFactorRequired(),
                'alert_bruteforce' => SecurityService::bruteForceAlertsEnabled(),
                'form_retention_months' => (string) FormSubmission::retentionMonths(),
            ],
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
            'site_timezone' => ['nullable', 'timezone:all'],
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
            'shop_low_stock' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'shop_hold_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'shop_enable_whatsapp' => ['nullable', 'boolean'],
            'shop_enable_duitnow' => ['nullable', 'boolean'],
            'shop_duitnow_qr' => ['nullable', 'string', 'max:500'],
            'shop_bank_name' => ['nullable', 'string', 'max:120'],
            'shop_bank_account' => ['nullable', 'string', 'max:80'],
            'shop_bank_holder' => ['nullable', 'string', 'max:140'],
        ];

        if ($isSuperAdmin) {
            $rules['active_theme'] = ['required', 'string', Rule::in($themeSlugs ?: ['starter'])];
            $rules['site_locale'] = ['required', 'string', Rule::in($localeKeys)];
            $rules['client_brand_name'] = ['nullable', 'string', 'max:80'];

            if ($request->has('notifications_settings_present')) {
                $rules['notify_on_contact'] = ['nullable', 'boolean'];
                $rules['notify_on_order'] = ['nullable', 'boolean'];
                $rules['notify_on_update'] = ['nullable', 'boolean'];
                $rules['notify_email_mode'] = ['nullable', Rule::in(['off', 'cpanel', 'smtp'])];
                $rules['notify_email_to'] = ['nullable', 'string', 'max:500'];
                $rules['notify_email_from'] = ['nullable', 'email', 'max:150'];
                $rules['notify_email_from_name'] = ['nullable', 'string', 'max:120'];
                $rules['notify_smtp_host'] = ['nullable', 'string', 'max:200'];
                $rules['notify_smtp_port'] = ['nullable', 'integer', 'min:1', 'max:65535'];
                $rules['notify_smtp_encryption'] = ['nullable', Rule::in(['ssl', 'tls', 'none', ''])];
                $rules['notify_smtp_username'] = ['nullable', 'string', 'max:200'];
                $rules['notify_smtp_password'] = ['nullable', 'string', 'max:300'];
                $rules['notify_clear_smtp_password'] = ['nullable', 'boolean'];
                $rules['notify_telegram_enabled'] = ['nullable', 'boolean'];
                $rules['notify_telegram_token'] = ['nullable', 'string', 'max:1000', function (string $field, mixed $value, Closure $fail): void {
                    if (is_string($value) && ! TelegramConnect::looksLikeToken(TelegramConnect::cleanToken($value))) {
                        $fail(__('cms.notifications.err_telegram_token'));
                    }
                }];
                $rules['notify_clear_telegram_token'] = ['nullable', 'boolean'];
                $rules['notify_telegram_chat_id'] = ['nullable', 'string', 'max:80'];
            }

            if ($request->has('security_settings_present')) {
                $rules['security_admin_path'] = ['nullable', 'string', 'max:40'];
                $rules['security_require_2fa'] = ['nullable', 'boolean'];
                $rules['security_alert_bruteforce'] = ['nullable', 'boolean'];
                $rules['form_retention_months'] = ['nullable', Rule::in(FormSubmission::RETENTION_CHOICES)];
            }
        }

        $validated = $request->validate($rules);
        // What a refused form gets back. Passwords stay out of the session.
        $typed = $request->except(['notify_smtp_password', 'notify_telegram_token']);

        // Switching theme here gets the same checks as Activate in Themes: a theme that fails the
        // security scan or would show empty pages is sent there, where its problems are listed.
        $newTheme = (string) ($validated['active_theme'] ?? '');
        if ($isSuperAdmin && $newTheme !== '' && $newTheme !== Cms::activeTheme()) {
            $dir = ExtensionSlug::directory(ThemeManager::themesPath(), $newTheme);
            if ($dir === null || ! ExtensionSecurityScanner::validateThemeDirectory($dir)['valid'] || ThemeTemplateCheck::forTheme($newTheme) !== []) {
                return back()->withInput($typed)->withErrors(['active_theme' => __('cms.settings.active_theme_use_themes')]);
            }
        }

        if ($isSuperAdmin && $request->has('notifications_settings_present') && $lockedOut = $this->accountsLosingLoginCodes($request)) {
            return back()->withInput($typed)->withErrors(['notify_email_mode' => __('cms.notifications.still_used_for_2fa', ['accounts' => implode(', ', $lockedOut)])]);
        }

        if ($isSuperAdmin && $request->has('notifications_settings_present') && NotificationService::needsSmtpPasswordAgain($request->all())) {
            return back()->withInput($typed)->withErrors(['notify_smtp_password' => __('cms.notifications.smtp_password_again')]);
        }

        $newAdminPath = null;
        if ($isSuperAdmin && $request->has('security_settings_present') && trim((string) env('MUDAH_ADMIN_PATH', '')) === '') {
            $rawAdminPath = (string) ($validated['security_admin_path'] ?? '');
            $sanitizedPath = SecurityService::sanitizeAdminPrefix($rawAdminPath);
            // The blog and existing pages already answer at their own address, which would hide the admin.
            $takenBySite = $sanitizedPath !== null && $sanitizedPath !== SecurityService::resolveAdminPrefix()
                && ($sanitizedPath === Cms::blogSlug() || Page::query()->where('slug', $sanitizedPath)->exists());
            if ($sanitizedPath === null || $takenBySite) {
                return back()
                    ->withInput($typed)
                    ->withErrors(['security_admin_path' => __('cms.security.invalid_admin_path')]);
            }
            $newAdminPath = $sanitizedPath;
        }

        $groupMap = [
            'site_title' => 'general',
            'site_tagline' => 'general',
            'site_timezone' => 'general',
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
            'shop_low_stock' => 'shop',
            'shop_hold_hours' => 'shop',
            'shop_duitnow_qr' => 'shop',
            'shop_bank_name' => 'shop',
            'shop_bank_account' => 'shop',
            'shop_bank_holder' => 'shop',
            'active_theme' => 'technical',
            'site_locale' => 'technical',
            'client_brand_name' => 'technical',
        ];

        // Handle dynamic Social Media links array when present in form
        $cleanSocials = null;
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
        }

        $notifyKeys = [
            'notify_on_contact', 'notify_on_order', 'notify_on_update',
            'notify_email_mode', 'notify_email_to', 'notify_email_from', 'notify_email_from_name',
            'notify_smtp_host', 'notify_smtp_port', 'notify_smtp_encryption', 'notify_smtp_username',
            'notify_smtp_password', 'notify_clear_smtp_password',
            'notify_telegram_enabled', 'notify_telegram_token', 'notify_clear_telegram_token', 'notify_telegram_chat_id',
            'security_admin_path', 'security_require_2fa', 'security_alert_bruteforce', 'form_retention_months',
        ];

        unset($validated['social_links'], $validated['shop_enable_whatsapp'], $validated['shop_enable_duitnow']);
        foreach ($notifyKeys as $nk) {
            unset($validated[$nk]);
        }

        $watchedBefore = $this->watchedSettings();
        $routeBefore = NotificationService::alertRoute();

        $oldAdminPath = SecurityService::resolveAdminPrefix();

        // All or nothing: an error half-way must not leave some settings saved and others not.
        $saved = DB::transaction(function () use ($request, $validated, $cleanSocials, $groupMap, $isSuperAdmin, $newAdminPath) {
            if (SettingsVersion::changedSinceOpened(SettingsVersion::SETTINGS, $request)) {
                return false;
            }
            if ($cleanSocials !== null) {
                Cms::setSetting('social_links', json_encode($cleanSocials), 'social');
            }
            foreach ($validated as $key => $value) {
                if (in_array($key, ['site_logo', 'shop_duitnow_qr'], true)) {
                    $value = HtmlSanitizer::sanitizeImageUrl($value ?? '');
                }

                if ($key === 'shop_currency') {
                    $value = trim((string) $value) ?: 'RM';
                }

                if ($key === 'shop_hold_hours') {
                    $value = $value === null || $value === '' ? (string) Order::HOLD_HOURS_DEFAULT : (string) (int) $value;
                }

                if ($key === 'shop_low_stock') {
                    $value = $value === null || $value === '' ? (string) Product::LOW_STOCK_DEFAULT : (string) (int) $value;
                }

                Cms::setSetting($key, $value ?? '', $groupMap[$key] ?? 'general');
            }

            if ($request->has('shop_settings_present')) {
                Cms::setSetting('shop_enable_whatsapp', $request->boolean('shop_enable_whatsapp') ? '1' : '0', 'shop');
                Cms::setSetting('shop_enable_duitnow', $request->boolean('shop_enable_duitnow') ? '1' : '0', 'shop');
            }

            if ($isSuperAdmin && $request->has('modules_settings_present')) {
                foreach (['shop', 'gallery', 'bio_links', 'blog'] as $mod) {
                    Cms::setSetting('module_'.$mod, $request->boolean('module_'.$mod) ? '1' : '0', 'modules');
                }
            }

            if ($isSuperAdmin && $request->has('notifications_settings_present')) {
                NotificationService::saveConfig([
                    'notify_on_contact' => $request->boolean('notify_on_contact'),
                    'notify_on_order' => $request->boolean('notify_on_order'),
                    'notify_on_update' => $request->boolean('notify_on_update'),
                    'notify_email_mode' => $request->input('notify_email_mode', 'off'),
                    'notify_email_to' => $request->input('notify_email_to', ''),
                    'notify_email_from' => $request->input('notify_email_from', ''),
                    'notify_email_from_name' => $request->input('notify_email_from_name', ''),
                    'notify_smtp_host' => $request->input('notify_smtp_host', ''),
                    'notify_smtp_port' => $request->input('notify_smtp_port', 465),
                    'notify_smtp_encryption' => $request->input('notify_smtp_encryption', 'ssl'),
                    'notify_smtp_username' => $request->input('notify_smtp_username', ''),
                    'notify_smtp_password' => $request->input('notify_smtp_password', ''),
                    'notify_clear_smtp_password' => $request->boolean('notify_clear_smtp_password'),
                    'notify_telegram_enabled' => $request->boolean('notify_telegram_enabled'),
                    'notify_telegram_token' => $request->input('notify_telegram_token', ''),
                    'notify_clear_telegram_token' => $request->boolean('notify_clear_telegram_token'),
                    'notify_telegram_chat_id' => $request->input('notify_telegram_chat_id', ''),
                ]);
            }

            if ($isSuperAdmin && $request->has('security_settings_present')) {
                if ($newAdminPath !== null) {
                    Cms::setSetting('security_admin_path', $newAdminPath, 'security');
                }
                Cms::setSetting('security_require_2fa', $request->boolean('security_require_2fa') ? '1' : '0', 'security');
                Cms::setSetting('security_alert_bruteforce', $request->boolean('security_alert_bruteforce') ? '1' : '0', 'security');
                Cms::setSetting('form_retention_months', (string) $request->input('form_retention_months', '0'), 'security');
            }

            if ($isSuperAdmin && $request->has('technical_settings_present')) {
                Cms::setSetting('lock_section_structure', $request->boolean('lock_section_structure') ? '1' : '0', 'technical');
            }

            return true;
        }, 3);
        Cms::flushMemoryCache();
        if (! $saved) {
            return back()->withInput($typed)
                ->withErrors(['edit_version' => __('cms.common.edit_clash_no_history')]);
        }

        $this->reportWatchedChanges($request, $watchedBefore, $routeBefore);

        if ($isSuperAdmin && $request->has('security_settings_present')) {
            FormSubmission::pruneExpired(force: true);
            SecurityLog::record(
                'security_settings_updated',
                'warning',
                $request->user(),
                $request->user()?->email,
                'Admin path: /'.($newAdminPath ?? $oldAdminPath).', Require 2FA: '.($request->boolean('security_require_2fa') ? 'ON' : 'OFF')
            );
        }

        if ($isSuperAdmin && ! empty($validated['active_theme'])) {
            ThemeManager::syncAssetsToPublic((string) $validated['active_theme']);
        }

        Cms::flushMemoryCache();

        if ($newAdminPath !== null && $newAdminPath !== $oldAdminPath) {
            return redirect()
                ->to(url('/'.$newAdminPath.'/settings').'#security-section')
                ->with('success', __('cms.security.admin_path_changed', ['url' => url('/'.$newAdminPath)]));
        }

        return redirect()
            ->route('admin.settings.edit')
            ->with('success', __('cms.settings.updated'));
    }

    /**
     * Accounts that get their sign-in codes by a channel this save would switch off. They could no
     * longer sign in, so the save is refused until they use another method.
     *
     * @return list<string>
     */
    private function accountsLosingLoginCodes(Request $request): array
    {
        $now = NotificationService::configSummary();
        $losing = [];
        if ($now['email_mode'] !== NotificationService::EMAIL_MODE_OFF
            && $request->input('notify_email_mode', NotificationService::EMAIL_MODE_OFF) === NotificationService::EMAIL_MODE_OFF) {
            $losing[] = 'email';
        }
        if ($now['has_telegram_token'] && trim($now['telegram_chat_id']) !== ''
            && ($request->boolean('notify_clear_telegram_token') || trim((string) $request->input('notify_telegram_chat_id')) === '')) {
            $losing[] = 'telegram';
        }

        return $losing === [] || ! SecurityService::hasTwoFactorSchema() ? [] : User::query()
            ->whereIn('two_factor_method', $losing)->whereNotNull('two_factor_confirmed_at')
            ->orderBy('email')->pluck('email')->all();
    }

    /** @return array<string, string> */
    private function watchedSettings(): array
    {
        Cms::flushMemoryCache();

        // Never saved counts as what the site does without it, so the first save of an untouched form is not a change.
        $unsaved = [
            'notify_email_mode' => NotificationService::EMAIL_MODE_OFF, 'notify_telegram_enabled' => '0',
            'notify_smtp_port' => '465', 'notify_smtp_encryption' => 'ssl',
            'notify_on_contact' => '1', 'notify_on_order' => '1', 'notify_on_update' => '1', 'security_alert_bruteforce' => '1',
            'shop_enable_whatsapp' => '1', 'shop_enable_duitnow' => PaymentManager::duitnowTicked() ? '1' : '0',
        ];

        return collect(array_merge(...array_values(self::WATCHED_KEYS)))->mapWithKeys(function (string $k) use ($unsaved): array {
            $value = (string) Cms::setting($k, $unsaved[$k] ?? '');
            // The same password typed again is encrypted differently, so compare what is inside.
            if ($value !== '' && str_ends_with($k, '_enc')) {
                $value = (string) rescue(fn () => Crypt::decryptString($value), $value, false);
            }

            return [$k => $value];
        })->all();
    }

    /**
     * Log and report changes to where buyers pay and where alerts go.
     *
     * @param  array<string, string>  $before
     * @param  array<string, mixed>  $routeBefore
     */
    private function reportWatchedChanges(Request $request, array $before, array $routeBefore): void
    {
        $after = $this->watchedSettings();
        $user = $request->user();
        foreach (self::WATCHED_KEYS as $event => $keys) {
            $changed = array_filter($keys, fn ($k) => $after[$k] !== $before[$k]);
            if ($changed === []) {
                continue;
            }

            // Saved passwords and tokens ("_enc") are named, never shown.
            $lines = array_map(fn ($k) => $k.': '.(str_ends_with($k, '_enc') ? '***' : "\"{$before[$k]}\" -> \"{$after[$k]}\""), $changed);
            $details = __('cms.mail.changed_by', ['email' => $user->email, 'role' => $user->role])."\n".implode("\n", $lines);

            SecurityLog::record($event, 'warning', $user, $user->email, mb_substr($details, 0, 1000));
            // First the way alerts went before this save: whoever changed the account may have sent the
            // alerts elsewhere, or turned them off, at the same time.
            NotificationService::notifySecurityAlert(__('cms.mail.alert_'.$event), $details, [$routeBefore, NotificationService::alertRoute()]);
        }
    }

    public function testEmail(): RedirectResponse
    {
        $result = NotificationService::sendTestEmail();

        return redirect()
            ->to(route('admin.settings.edit').'#notifications-section')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** Step one of connecting Telegram: checks the token and gives the link that opens the bot. */
    public function connectTelegram(Request $request): JsonResponse
    {
        $typed = $request->validate(['token' => ['nullable', 'string', 'max:1000']])['token'] ?? '';
        $token = TelegramConnect::cleanToken((string) $typed);

        try {
            return response()->json(TelegramConnect::begin($request->user(), $token !== '' ? $token : NotificationService::decryptedTelegramToken()));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Step two, asked every few seconds while the owner taps Start: saves the chat once the code arrives. */
    public function checkTelegram(Request $request): JsonResponse
    {
        try {
            $found = TelegramConnect::find($request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($found === null || isset($found['other_message'])) {
            return response()->json(['connected' => false] + ($found ?? []));
        }

        if (! isset($found['done'])) {
            $watchedBefore = $this->watchedSettings();
            $routeBefore = NotificationService::alertRoute();
            // The settings form is still open. It gets the new version only if nobody else saved meanwhile, and
            // the version is read right here: a save that comes a moment later must still give a warning.
            $newVersion = DB::transaction(function () use ($request, $found): ?string {
                $pageIsCurrent = ! SettingsVersion::changedSinceOpened(SettingsVersion::SETTINGS, $request);
                NotificationService::saveTelegram($found['token'], $found['chat_id']);

                return $pageIsCurrent ? SettingsVersion::current(SettingsVersion::SETTINGS) : null;
            }, 3);
            $done = [
                'connected' => true,
                'chat_id' => $found['chat_id'],
                'message' => __('cms.notifications.connect_done', ['name' => $found['name']]),
                'edit_version' => $newVersion,
            ];
            TelegramConnect::finish($request->user(), $done + ['opened' => $request->input('edit_version')]);
            $this->reportWatchedChanges($request, $watchedBefore, $routeBefore);
            NotificationService::sendTelegramConnected();

            return response()->json($done);
        }

        $done = $found['done'];
        // Another page of the same admin may be asking: the new version is only for the one that connected.
        if ($done['opened'] !== $request->input('edit_version')) {
            $done['edit_version'] = null;
        }
        unset($done['opened']);

        return response()->json($done);
    }

    public function testTelegram(): RedirectResponse
    {
        $result = NotificationService::sendTestTelegram();

        return redirect()
            ->to(route('admin.settings.edit').'#notifications-section')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
