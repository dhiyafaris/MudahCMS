<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiToken;
use App\Models\SecurityLog;
use App\Support\AddonManager;
use App\Support\Ai\AiAddonSpec;
use App\Support\Ai\AiThemeClient;
use App\Support\Ai\AiThemeSpec;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\NotificationService;
use App\Support\Security\PasswordCheck;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use App\Support\ThemeTemplateCheck;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Super Admin AI Studio (2 Tabs: AI Theme Studio + AI Add-on Studio):
 * 1. BYOK AI Theme & Add-on Designer (Gemini, OpenAI, Claude, OpenRouter, Custom)
 * 2. Free Copy-Paste Prompt & Bundle Import Mode
 * 3. External AI Connector (Scoped API Tokens + MCP / REST Connection Kit)
 */
class AiThemeStudioController extends Controller
{
    /** Seconds after which no further AI round is started or waited for. */
    private const EXTRA_ROUND_DEADLINE = 90;

    public function index(Request $request): View
    {
        $themes = ThemeManager::all();
        $currentMode = SiteMode::current();
        $defaultAuthor = trim((string) ($request->user()?->name ?: 'Custom Studio'));
        $activeTab = in_array((string) $request->query('tab', session('ai_active_tab', 'themes')), ['themes', 'addons'], true)
            ? (string) $request->query('tab', session('ai_active_tab', 'themes'))
            : 'themes';

        return view('admin.ai-themes.index', [
            'activeTab' => $activeTab,
            'providers' => AiThemeClient::providers(),
            'aiConfig' => AiThemeClient::configSummary(),
            'modes' => SiteMode::all(),
            'currentMode' => $currentMode,
            'defaultAuthor' => $defaultAuthor,
            'themes' => $themes,
            'addons' => AddonManager::all(),
            'allowedSlots' => ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS,
            'slotOptions' => AddonManager::slotOptions(),
            'tokens' => AiApiToken::query()->with('user:id,name')->latest('id')->get(),
            'copyPrompt' => AiThemeSpec::copyPastePrompt('', $currentMode, 'ai-custom-theme', $defaultAuthor),
            'addonCopyPrompt' => AiAddonSpec::copyPastePrompt('', 'shortcode', 'ai-custom-addon', $defaultAuthor),
            'apiBaseUrl' => url('/api/ai/v1'),
            'mcpEndpoint' => url('/api/ai/v1/mcp'),
        ]);
    }

    /** The provider's current models, for the "Show available models" button. */
    public function models(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ai_provider' => ['required', Rule::in(array_keys(AiThemeClient::providers()))],
            'ai_base_url' => ['nullable', 'url', 'max:300'],
            'ai_api_key' => ['nullable', 'string', 'max:400'],
        ]);

        try {
            return response()->json(['models' => AiThemeClient::availableModels(
                $validated['ai_provider'],
                $validated['ai_api_key'] ?? null,
                $validated['ai_base_url'] ?? null
            )]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function saveProvider(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ai_provider' => ['required', Rule::in(array_keys(AiThemeClient::providers()))],
            'ai_model' => ['required', 'string', 'max:120'],
            'ai_base_url' => ['nullable', 'url', 'max:300'],
            'ai_api_key' => ['nullable', 'string', 'max:400'],
            'clear_key' => ['nullable', 'boolean'],
        ]);

        $keyRemoved = AiThemeClient::saveConfig(
            $validated['ai_provider'],
            $validated['ai_model'],
            $validated['ai_api_key'] ?? null,
            $validated['ai_base_url'] ?? null,
            $request->boolean('clear_key')
        );

        $returnTab = (string) $request->input('return_tab', 'themes');
        $params = $returnTab === 'addons' ? ['tab' => 'addons'] : [];

        return redirect()
            ->route('admin.ai-themes.index', $params)
            ->with('ai_active_tab', $returnTab === 'addons' ? 'addons' : 'themes')
            ->with('success', __($keyRemoved ? 'cms.ai.provider_saved_key_removed' : 'cms.ai.provider_saved'));
    }

    /**
     * Generate a brand-new Zero-PHP theme or iteratively refine an existing theme via BYOK AI,
     * with automatic Zero-PHP Security Scanner validation & 1 automatic self-healing retry.
     */
    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'author' => ['nullable', 'string', 'max:100'],
            'target_mode' => ['required', Rule::in(SiteMode::keys())],
            'prompt' => ['required', 'string', 'min:8', 'max:2000'],
            'refine_slug' => ['nullable', 'string', 'max:60'],
            'publish_now' => ['nullable', 'boolean'],
        ]);

        $slug = ExtensionSlug::normalize($validated['slug']);
        if ($slug === '' || in_array($slug, ['core', 'admin'], true) || ThemeManager::isBuiltIn($slug)) {
            return back()->withInput()->withErrors(['slug' => __('cms.ai.reserved_slug')]);
        }

        $targetMode = $validated['target_mode'];
        $author = trim((string) (($validated['author'] ?? '') ?: ($request->user()?->name ?: 'Custom Studio')));
        $publishNow = $request->boolean('publish_now', false);
        $systemPrompt = AiThemeSpec::systemPrompt($targetMode, $author);

        $userPrompt = "Theme slug: {$slug}\nTheme author: {$author}\nWebsite concept mode: {$targetMode}\nDesign brief:\n{$validated['prompt']}";

        $refineSlug = trim((string) ($validated['refine_slug'] ?? ''));
        if ($refineSlug !== '') {
            $existingFiles = AiThemeSpec::readThemeContextFiles($refineSlug);
            if ($existingFiles !== []) {
                $userPrompt .= "\n\nEXISTING THEME FILES TO REFINE (preserve valid layout slots and improve according to the brief):\n"
                    .json_encode($existingFiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            }
        }

        $startedAt = now();
        try {
            $rawResponse = AiThemeClient::complete($systemPrompt, $userPrompt);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['prompt' => $e->getMessage()]);
        }

        $attemptResult = $this->parseAndApply($slug, $rawResponse, $request->user()?->id, $publishNow, $author);

        // Automatic 1-pass self-healing repair if AI returned invalid JSON or failed security/syntax scan
        if (! $attemptResult['ok'] && ($left = $this->secondsForAnotherRound($startedAt)) > 0) {
            $repairPrompt = "Your previous output failed Mudah CMS validation with these errors:\n- "
                .implode("\n- ", $attemptResult['errors'])
                ."\n\nFix ALL errors above (remember: ZERO PHP, valid JSON, balanced {{#if}}/{{#each}} tags, all 5 {{{ slot.* }}} tags in templates/layout.html) and return ONLY the corrected JSON bundle for slug '{$slug}'.";

            try {
                $repairedRaw = AiThemeClient::complete($systemPrompt, $userPrompt."\n\n".$repairPrompt, timeout: $left);
                $attemptResult = $this->parseAndApply($slug, $repairedRaw, $request->user()?->id, $publishNow, $author);
            } catch (Throwable $e) {
                return back()->withInput()->withErrors(['prompt' => __('cms.ai.repair_failed', ['error' => $e->getMessage()])]);
            }
        }

        if (! $attemptResult['ok']) {
            return back()->withInput()->withErrors([
                'prompt' => __('cms.ai.validation_failed').' '.implode(' | ', $attemptResult['errors']),
            ]);
        }

        // The theme is valid but some pages would come out empty: one round for the AI to fix them,
        // editing its own bundle. The answer is saved only if it has fewer problems; otherwise the
        // first version stays, and AI Studio lists what is left.
        if ($attemptResult['warnings'] !== [] && ($left = $this->secondsForAnotherRound($startedAt)) > 0) {
            $fixPrompt = "Your theme passed validation, but these parts will come out empty for visitors:\n- "
                .implode("\n- ", $attemptResult['warnings'])
                ."\n\nYOUR PREVIOUS BUNDLE:\n".json_encode($attemptResult['files'], JSON_UNESCAPED_SLASHES)
                ."\n\nKeep the design. Change only what is needed to fix ALL of them, using the variables each template receives (see page_variables in the spec), and return ONLY the full corrected JSON bundle for slug '{$slug}'.";

            try {
                $fixed = AiThemeSpec::parseBundleFromText(AiThemeClient::complete($systemPrompt, $userPrompt."\n\n".$fixPrompt, timeout: $left));
                $fixedFiles = $fixed['ok'] ? $this->applyAuthorOverride($fixed['files'], $author) : [];
                if ($fixedFiles !== [] && count(ThemeTemplateCheck::forBundle($slug, $fixedFiles)) < count($attemptResult['warnings'])) {
                    $applied = ThemeManager::applyBundle($slug, $fixedFiles, $request->user()?->id, $publishNow);
                    if ($applied['ok']) {
                        $attemptResult = $applied + ['files' => $fixedFiles];
                    }
                }
            } catch (Throwable $e) {
                // Keep the first version: it is saved and valid, and its warnings are shown.
                Log::warning("AI Studio: the extra round of fixes for theme [{$slug}] failed: ".$e->getMessage());
            }
        }

        $msgKey = match (true) {
            $attemptResult['published'] => 'cms.ai.generated_published',
            $attemptResult['held_back'] => 'cms.ai.generated_held_back',
            default => 'cms.ai.generated_draft',
        };

        return redirect()
            ->route('admin.ai-themes.index')
            ->with('success', __($msgKey, ['slug' => $attemptResult['slug']]))
            ->with('ai_preview_slug', $attemptResult['slug']);
    }

    /**
     * Free Copy-Paste Mode: import raw AI theme bundle pasted from ChatGPT / Gemini / Claude Web.
     */
    public function importJson(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'import_slug' => ['nullable', 'string', 'max:60'],
            'import_author' => ['nullable', 'string', 'max:100'],
            'bundle_json' => ['required', 'string', 'min:20'],
            'publish_now' => ['nullable', 'boolean'],
        ]);

        $parsed = AiThemeSpec::parseBundleFromText($validated['bundle_json']);
        if (! $parsed['ok']) {
            return back()->withInput()->withErrors(['bundle_json' => $parsed['error']]);
        }

        $slug = ExtensionSlug::normalize((string) (($validated['import_slug'] ?? '') ?: ($parsed['slug'] ?? '')));
        if ($slug === '') {
            $slug = 'ai-theme-'.strtolower(Str::random(5));
        }

        $files = $this->applyAuthorOverride($parsed['files'], trim((string) ($validated['import_author'] ?? '')));

        $applied = ThemeManager::applyBundle(
            $slug,
            $files,
            $request->user()?->id,
            $request->boolean('publish_now', false)
        );

        if (! $applied['ok']) {
            return back()->withInput()->withErrors([
                'bundle_json' => __('cms.ai.validation_failed').' '.implode(' | ', $applied['errors']),
            ]);
        }

        $msgKey = match (true) {
            $applied['published'] => 'cms.ai.generated_published',
            $applied['held_back'] => 'cms.ai.generated_held_back',
            default => 'cms.ai.generated_draft',
        };

        return redirect()
            ->route('admin.ai-themes.index')
            ->with('success', __($msgKey, ['slug' => $applied['slug']]))
            ->with('ai_preview_slug', $applied['slug']);
    }

    public function createToken(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token_name' => ['required', 'string', 'max:100'],
            'allow_publish' => ['nullable', 'boolean'],
            'expires_in' => ['nullable', Rule::in(AiApiToken::EXPIRY_CHOICES)],
            'theme_slugs' => ['nullable', 'string', 'max:500'],
            'current_password' => ['required', 'string'],
        ]);

        $themeSlugs = [];
        foreach (preg_split('/[\s,]+/', (string) ($validated['theme_slugs'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            if (! ExtensionSlug::isValid($raw)) {
                return back()->withInput()->withErrors(['theme_slugs' => __('cms.ai.token_slugs_invalid', ['slug' => $raw])]);
            }
            $themeSlugs[] = $raw;
        }

        // A token works without signing in, so a few minutes at an open session must not be enough to make one.
        $user = $request->user();
        if ($error = PasswordCheck::error($user, $validated['current_password'])) {
            return back()->withInput($request->except('current_password'))->withErrors(['current_password' => $error]);
        }

        $abilities = ['themes:read', 'themes:write'];
        if ($request->boolean('allow_publish')) {
            $abilities[] = 'themes:publish';
        }

        $expiresIn = (string) ($validated['expires_in'] ?? AiApiToken::DEFAULT_EXPIRY);
        $expiresAt = $expiresIn === 'never' ? null : now()->addDays((int) $expiresIn);

        $issued = AiApiToken::issue($user, $validated['token_name'], $abilities, $expiresAt, array_values(array_unique($themeSlugs)));
        SecurityLog::record('ai_token_created', 'warning', $user, $user->email, "Created AI access token {$issued['model']->token_prefix} (".implode(', ', $abilities).", expires: {$expiresIn}).");
        NotificationService::notifySecurityAlert(__('cms.mail.alert_ai_token_created'), __('cms.mail.alert_ai_token_created_body', [
            'admin' => $user->email,
            'name' => $issued['model']->name,
            'expires' => __('cms.ai.token_expiry_'.$expiresIn),
        ]));

        return redirect()
            ->route('admin.ai-themes.index')
            ->with('success', __('cms.ai.token_created'))
            ->with('new_ai_token', $issued['plain_text']);
    }

    public function revokeToken(AiApiToken $token): RedirectResponse
    {
        $token->update(['revoked_at' => now()]);

        return redirect()
            ->route('admin.ai-themes.index')
            ->with('success', __('cms.ai.token_revoked'));
    }

    /**
     * @return array{ok: bool, slug: string, published: bool, errors: list<string>, files: array<string, string>, held_back?: bool, warnings?: list<string>}
     */
    private function parseAndApply(string $slug, string $rawResponse, ?int $userId, bool $publish, string $author = ''): array
    {
        $parsed = AiThemeSpec::parseBundleFromText($rawResponse);
        if (! $parsed['ok']) {
            return [
                'ok' => false,
                'slug' => $slug,
                'published' => false,
                'errors' => [$parsed['error'] ?? 'Invalid JSON bundle.'],
                'files' => [],
            ];
        }

        $files = $this->applyAuthorOverride($parsed['files'], $author);

        return ThemeManager::applyBundle($slug, $files, $userId, $publish) + ['files' => $files];
    }

    /**
     * Override theme.json "author" with the admin's chosen Author name when specified.
     *
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    private function applyAuthorOverride(array $files, string $author): array
    {
        $cleanAuthor = trim($author);
        if ($cleanAuthor === '' || ! isset($files['theme.json'])) {
            return $files;
        }

        $decoded = json_decode($files['theme.json'], true);
        if (is_array($decoded)) {
            $decoded['author'] = $cleanAuthor;
            $files['theme.json'] = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        }

        return $files;
    }

    /**
     * Many hosts and proxies cut a request off after about 100 seconds. Another AI round usually
     * takes as long as what came before, so it runs only when that still fits: the seconds it may
     * take, or 0 when there is no time.
     */
    private function secondsForAnotherRound(CarbonInterface $startedAt): int
    {
        $spent = (int) ceil($startedAt->diffInSeconds(now(), true));
        $left = self::EXTRA_ROUND_DEADLINE - $spent;

        return $left >= $spent ? $left : 0;
    }

    /**
     * Super Admin ONLY: Generate a Zero-PHP & Zero-JS Add-on via BYOK AI (with 1-pass auto-repair).
     */
    public function generateAddon(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'addon_slug' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'addon_author' => ['nullable', 'string', 'max:100'],
            'addon_slot' => ['required', Rule::in(ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS)],
            'addon_prompt' => ['required', 'string', 'min:8', 'max:2000'],
            'enable_now' => ['nullable', 'boolean'],
        ]);

        $slug = ExtensionSlug::normalize($validated['addon_slug']);
        if ($slug === '' || in_array($slug, ['core', 'admin', 'contact-form'], true)) {
            return back()->withInput()->with('ai_active_tab', 'addons')->withErrors(['addon_slug' => __('cms.ai.addon_reserved_slug')]);
        }

        $slot = $validated['addon_slot'];
        $author = trim((string) (($validated['addon_author'] ?? '') ?: ($request->user()?->name ?: 'Custom Studio')));
        $enableNow = $request->boolean('enable_now', false);
        $systemPrompt = AiAddonSpec::systemPrompt($slot, $author);
        $userPrompt = "Add-on slug: {$slug}\nAdd-on author: {$author}\nPlacement slot: {$slot}\nDesign brief:\n{$validated['addon_prompt']}";

        $startedAt = now();
        try {
            $rawResponse = AiThemeClient::complete($systemPrompt, $userPrompt, false);
        } catch (Throwable $e) {
            return back()->withInput()->with('ai_active_tab', 'addons')->withErrors(['addon_prompt' => $e->getMessage()]);
        }

        $attempt = $this->parseAndApplyAddon($slug, $rawResponse, $enableNow, $request->user()?->id, $author);

        if (! $attempt['ok'] && ($left = $this->secondsForAnotherRound($startedAt)) > 0) {
            $repairPrompt = "Your previous add-on output failed Mudah CMS Zero-PHP & Zero-JS validation with these errors:\n- "
                .implode("\n- ", $attempt['errors'])
                ."\n\nFix ALL errors above (ZERO PHP, ZERO JS, NO <script> or on*= handlers, valid addon.json, balanced {{#if}}/{{#each}} tags) and output ONLY the corrected === FILE: ... === block for slug '{$slug}'.";

            try {
                $repairedRaw = AiThemeClient::complete($systemPrompt, $userPrompt."\n\n".$repairPrompt, false, $left);
                $attempt = $this->parseAndApplyAddon($slug, $repairedRaw, $enableNow, $request->user()?->id, $author);
            } catch (Throwable $e) {
                return back()->withInput()->with('ai_active_tab', 'addons')->withErrors(['addon_prompt' => __('cms.ai.repair_failed', ['error' => $e->getMessage()])]);
            }
        }

        if (! $attempt['ok']) {
            return back()->withInput()->with('ai_active_tab', 'addons')->withErrors([
                'addon_prompt' => __('cms.ai.addon_validation_failed').' '.implode(' | ', $attempt['errors']),
            ]);
        }

        $msgKey = $attempt['enabled'] ? 'cms.ai.addon_generated_enabled' : 'cms.ai.addon_generated_draft';

        return redirect()
            ->route('admin.ai-themes.index', ['tab' => 'addons'])
            ->with('ai_active_tab', 'addons')
            ->with('success', __($msgKey, ['slug' => $attempt['slug']]))
            ->with('ai_addon_slug', $attempt['slug']);
    }

    /**
     * Super Admin ONLY: Free Copy-Paste Mode for AI-generated Zero-PHP & Zero-JS Add-ons.
     */
    public function importAddon(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'import_addon_slug' => ['nullable', 'string', 'max:60'],
            'import_addon_author' => ['nullable', 'string', 'max:100'],
            'addon_bundle' => ['required', 'string', 'min:20'],
            'enable_now' => ['nullable', 'boolean'],
        ]);

        $parsed = AiAddonSpec::parseBundleFromText($validated['addon_bundle']);
        if (! $parsed['ok']) {
            return back()->withInput()->with('ai_active_tab', 'addons')->withErrors(['addon_bundle' => $parsed['error']]);
        }

        $slug = ExtensionSlug::normalize((string) (($validated['import_addon_slug'] ?? '') ?: ($parsed['slug'] ?? '')));
        if ($slug === '') {
            $slug = 'ai-addon-'.strtolower(Str::random(5));
        }

        $files = $this->applyAddonAuthorOverride($parsed['files'], trim((string) ($validated['import_addon_author'] ?? '')));
        $applied = AddonManager::applyBundle($slug, $files, $request->boolean('enable_now', false), $request->user()?->id);

        if (! $applied['ok']) {
            return back()->withInput()->with('ai_active_tab', 'addons')->withErrors([
                'addon_bundle' => __('cms.ai.addon_validation_failed').' '.implode(' | ', $applied['errors']),
            ]);
        }

        $msgKey = $applied['enabled'] ? 'cms.ai.addon_generated_enabled' : 'cms.ai.addon_generated_draft';

        return redirect()
            ->route('admin.ai-themes.index', ['tab' => 'addons'])
            ->with('ai_active_tab', 'addons')
            ->with('success', __($msgKey, ['slug' => $applied['slug']]))
            ->with('ai_addon_slug', $applied['slug']);
    }

    /**
     * @return array{ok: bool, slug: string, enabled: bool, errors: list<string>}
     */
    private function parseAndApplyAddon(string $slug, string $rawResponse, bool $enable, ?int $userId, string $author = ''): array
    {
        $parsed = AiAddonSpec::parseBundleFromText($rawResponse);
        if (! $parsed['ok']) {
            return [
                'ok' => false,
                'slug' => $slug,
                'enabled' => false,
                'errors' => [$parsed['error'] ?? 'Invalid add-on bundle.'],
            ];
        }

        $files = $this->applyAddonAuthorOverride($parsed['files'], $author);

        return AddonManager::applyBundle($slug, $files, $enable, $userId);
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    private function applyAddonAuthorOverride(array $files, string $author): array
    {
        $cleanAuthor = trim($author);
        if ($cleanAuthor === '' || ! isset($files['addon.json'])) {
            return $files;
        }

        $decoded = json_decode($files['addon.json'], true);
        if (is_array($decoded)) {
            $decoded['author'] = $cleanAuthor;
            $files['addon.json'] = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        }

        return $files;
    }
}
