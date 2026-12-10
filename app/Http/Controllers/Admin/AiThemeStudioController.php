<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiToken;
use App\Support\Ai\AiThemeClient;
use App\Support\Ai\AiThemeSpec;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Super Admin AI Theme Studio:
 * 1. BYOK AI Theme Designer & Iterative Refiner (Gemini, OpenAI, Claude, OpenRouter, Custom)
 * 2. Free Copy-Paste Prompt & JSON Import Mode
 * 3. External AI Connector (Scoped API Tokens + MCP / REST Connection Kit)
 */
class AiThemeStudioController extends Controller
{
    public function index(Request $request): View
    {
        $themes = ThemeManager::all();
        $customThemes = array_filter($themes, fn (array $t) => $t['slug'] !== 'starter');
        $currentMode = SiteMode::current();
        $defaultAuthor = trim((string) ($request->user()?->name ?: 'Custom Studio'));

        return view('admin.ai-themes.index', [
            'providers' => AiThemeClient::providers(),
            'aiConfig' => AiThemeClient::configSummary(),
            'modes' => SiteMode::all(),
            'currentMode' => $currentMode,
            'defaultAuthor' => $defaultAuthor,
            'themes' => $themes,
            'customThemes' => $customThemes,
            'tokens' => AiApiToken::query()->with('user:id,name')->latest('id')->get(),
            'copyPrompt' => AiThemeSpec::copyPastePrompt('', $currentMode, 'ai-custom-theme', $defaultAuthor),
            'apiBaseUrl' => url('/api/ai/v1'),
            'mcpEndpoint' => url('/api/ai/v1/mcp'),
        ]);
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

        AiThemeClient::saveConfig(
            $validated['ai_provider'],
            $validated['ai_model'],
            $validated['ai_api_key'] ?? null,
            $validated['ai_base_url'] ?? null,
            $request->boolean('clear_key')
        );

        return redirect()
            ->route('admin.ai-themes.index')
            ->with('success', __('cms.ai.provider_saved'));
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

        $slug = Str::slug($validated['slug']);
        if ($slug === '' || in_array($slug, ['core', 'admin', 'starter'], true)) {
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

        try {
            $rawResponse = AiThemeClient::complete($systemPrompt, $userPrompt);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['prompt' => $e->getMessage()]);
        }

        $attemptResult = $this->parseAndApply($slug, $rawResponse, $request->user()?->id, $publishNow, $author);

        // Automatic 1-pass self-healing repair if AI returned invalid JSON or failed security/syntax scan
        if (! $attemptResult['ok']) {
            $repairPrompt = "Your previous output failed Mudah CMS validation with these errors:\n- "
                .implode("\n- ", $attemptResult['errors'])
                ."\n\nFix ALL errors above (remember: ZERO PHP, valid JSON, balanced {{#if}}/{{#each}} tags, all 5 {{{ slot.* }}} tags in templates/layout.html) and return ONLY the corrected JSON bundle for slug '{$slug}'.";

            try {
                $repairedRaw = AiThemeClient::complete($systemPrompt, $userPrompt."\n\n".$repairPrompt);
                $attemptResult = $this->parseAndApply($slug, $repairedRaw, $request->user()?->id, $publishNow, $author);
            } catch (Throwable $e) {
                return back()->withInput()->withErrors(['prompt' => 'Repair attempt failed: '.$e->getMessage()]);
            }
        }

        if (! $attemptResult['ok']) {
            return back()->withInput()->withErrors([
                'prompt' => __('cms.ai.validation_failed').' '.implode(' | ', $attemptResult['errors']),
            ]);
        }

        $msgKey = $attemptResult['published'] ? 'cms.ai.generated_published' : 'cms.ai.generated_draft';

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

        $slug = Str::slug((string) (($validated['import_slug'] ?? '') ?: ($parsed['slug'] ?? '')));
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

        $msgKey = $applied['published'] ? 'cms.ai.generated_published' : 'cms.ai.generated_draft';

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
        ]);

        $abilities = ['themes:read', 'themes:write'];
        if ($request->boolean('allow_publish', true)) {
            $abilities[] = 'themes:publish';
        }

        $issued = AiApiToken::issue($request->user(), $validated['token_name'], $abilities);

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
     * @return array{ok: bool, slug: string, published: bool, errors: list<string>}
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
            ];
        }

        $files = $this->applyAuthorOverride($parsed['files'], $author);
        $applied = ThemeManager::applyBundle($slug, $files, $userId, $publish);

        return [
            'ok' => $applied['ok'],
            'slug' => $applied['slug'],
            'published' => $applied['published'],
            'errors' => $applied['errors'],
        ];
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
}
