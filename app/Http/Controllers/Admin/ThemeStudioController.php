<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Revision;
use App\Models\SecurityLog;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\SettingsVersion;
use App\Support\ThemeManager;
use App\Support\ThemeTemplateCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class ThemeStudioController extends Controller
{
    /**
     * Visual Design Token Customizer (accessible to both Client/Editor and Super Admin).
     */
    public function customize(): View
    {
        $activeSlug = Cms::activeTheme();
        $theme = ThemeManager::find($activeSlug);
        $tokens = ThemeManager::getTokens($activeSlug);

        return view('admin.themes.customize', [
            'theme' => $theme,
            'tokens' => $tokens,
            'fontLibrary' => ThemeManager::fontLibrary(),
            'typoLayout' => ThemeManager::getTypographyAndLayout(),
            'footerConfig' => ThemeManager::getFooterConfig(),
            'siteLogoUrl' => Cms::siteLogoUrl() ?: '',
            'socialsCount' => count(Cms::socialLinks()),
            'revisions' => Revision::query()
                ->where('resource_type', Revision::TYPE_THEME_TOKENS)
                ->where('resource_key', $activeSlug)
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function updateTokens(Request $request): RedirectResponse
    {
        $activeSlug = Cms::activeTheme();
        $saved = DB::transaction(function () use ($request, $activeSlug): bool {
            if (SettingsVersion::changedSinceOpened(SettingsVersion::DESIGN, $request)) {
                return false;
            }
            $this->keepDesignVersion($request, $activeSlug, 'label_design_tokens');

            ThemeManager::saveTokens($activeSlug, $request->input('tokens', []));

            if ($request->has('typo_layout_present')) {
                ThemeManager::saveTypographyAndLayout($request->only([
                    'heading_font',
                    'heading_font_custom',
                    'body_font',
                    'body_font_custom',
                    'page_align',
                    'container_width',
                    'header_style',
                    'card_style',
                    'button_style',
                ]));
            }

            if ($request->has('footer_config_present')) {
                ThemeManager::saveFooterConfig([
                    'logo_mode' => $request->input('footer_logo_mode', 'none'),
                    'logo_url' => $request->input('footer_logo_url', ''),
                    'logo_height' => $request->input('footer_logo_height', 32),
                    'description' => $request->input('footer_description', ''),
                    'copyright' => $request->input('footer_copyright', ''),
                    'link_labels' => $request->input('footer_link_labels', []),
                    'link_urls' => $request->input('footer_link_urls', []),
                    'link_new_tabs' => $request->input('footer_link_new_tabs', []),
                    'show_auto_nav' => $request->boolean('footer_show_auto_nav'),
                    'show_contact' => $request->boolean('footer_show_contact'),
                    'show_socials' => $request->boolean('footer_show_socials'),
                    'bg_color' => $request->input('footer_bg_color', '#0f172a'),
                    'text_color' => $request->input('footer_text_color', '#cbd5e1'),
                    'size' => $request->input('footer_size', 'normal'),
                    'align' => $request->input('footer_align', 'left'),
                ]);
            }

            return true;
        }, 3);
        Cms::flushMemoryCache();
        if (! $saved) {
            return back()->withInput()->withErrors(['edit_version' => __('cms.common.edit_clash')]);
        }

        return redirect()
            ->route('admin.design.customize')
            ->with('success', __('cms.studio.tokens_saved'));
    }

    public function resetTokens(Request $request): RedirectResponse
    {
        $activeSlug = Cms::activeTheme();
        $this->keepDesignVersion($request, $activeSlug, 'label_design_tokens_reset');

        Cms::setSetting('theme_tokens_'.$activeSlug, '', 'design');
        ThemeManager::saveTypographyAndLayout([
            'heading_font' => 'default',
            'heading_font_custom' => '',
            'body_font' => 'default',
            'body_font_custom' => '',
            'page_align' => 'left',
            'container_width' => '1140px',
            'header_style' => 'classic',
            'card_style' => 'bordered',
            'button_style' => 'rounded',
        ]);
        ThemeManager::resetFooterConfig();
        Cms::flushMemoryCache();

        return redirect()
            ->route('admin.design.customize')
            ->with('success', __('cms.studio.tokens_reset'));
    }

    public function applyPreset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'preset' => ['required', 'string', 'max:60'],
        ]);

        $activeSlug = Cms::activeTheme();
        $this->keepDesignVersion($request, $activeSlug, 'label_design_tokens_preset');

        $applied = ThemeManager::applyPreset($activeSlug, $validated['preset']);
        if ($applied === null) {
            return back()->withErrors(['preset' => __('cms.studio.preset_not_found')]);
        }

        return redirect()
            ->route('admin.design.customize')
            ->with('success', __('cms.studio.preset_applied'));
    }

    /**
     * Super Admin Theme Studio Index (list, scan status, duplicate, upload ZIP, activate).
     */
    public function index(): View
    {
        $themes = ThemeManager::all();

        return view('admin.themes.index', [
            'themes' => $themes,
            'templateWarnings' => array_map(fn (string $slug) => ThemeTemplateCheck::forTheme($slug), array_combine(array_keys($themes), array_keys($themes))),
        ]);
    }

    public function activate(Request $request, string $slug): RedirectResponse
    {
        // Parts that would come out empty: the Themes page lists them, and Activate there asks first.
        $warnings = ThemeTemplateCheck::forTheme($slug);
        if ($warnings !== [] && ! $request->boolean('confirm_warnings')) {
            return redirect()
                ->route('admin.themes.index')
                ->withErrors(['theme' => __('cms.studio.activate_needs_confirm', ['theme' => $slug, 'count' => count($warnings)])]);
        }

        $res = ThemeManager::activate($slug);
        if (! $res['ok']) {
            return back()->withErrors(['theme' => implode(' ', $res['errors'])]);
        }

        $note = $warnings === [] ? '' : ' (confirmed with '.count($warnings).' theme check warnings)';
        SecurityLog::record('theme_activated', 'info', $request->user(), $request->user()?->email, "Activated theme '{$slug}'{$note}.");

        return redirect()
            ->route('admin.themes.index')
            ->with('success', __('cms.studio.theme_activated', ['theme' => $slug]));
    }

    public function duplicate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_slug' => ['required', 'string', 'max:80'],
            'new_slug' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'new_name' => ['required', 'string', 'max:100'],
        ]);

        $res = ThemeManager::duplicate(
            $validated['source_slug'],
            $validated['new_slug'],
            $validated['new_name']
        );

        if (! $res['ok']) {
            return back()->withInput()->withErrors(['new_slug' => $res['error'] ?? 'Could not create theme.']);
        }

        return redirect()
            ->route('admin.themes.editor', ['slug' => $res['slug']])
            ->with('success', __('cms.studio.theme_created', ['theme' => $res['slug']]));
    }

    public function uploadZip(Request $request): RedirectResponse
    {
        $request->validate([
            'theme_zip' => ['required', 'file', 'mimes:zip', 'max:10240'],
        ]);

        $zipFile = $request->file('theme_zip');
        $result = ExtensionSecurityScanner::stageAndValidateZip($zipFile->getRealPath(), 'theme');

        if (! $result['valid'] || ! $result['staging_dir'] || ! $result['slug']) {
            return back()->withErrors(['theme_zip' => $result['errors']]);
        }

        // Same name as an installed theme: wait for the Super Admin to compare versions and confirm.
        if (ExtensionReplacer::exists('theme', $result['slug'])) {
            ExtensionReplacer::hold('theme', $result['slug'], $result['staging_dir'], $result['manifest'] ?? []);

            return redirect()->route('admin.themes.index');
        }

        try {
            ExtensionReplacer::install('theme', $result['slug'], $result['staging_dir']);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['theme_zip' => $e->getMessage()]);
        }
        ThemeManager::syncAssetsToPublic($result['slug']);

        SecurityLog::record('theme_uploaded', 'warning', $request->user(), $request->user()?->email, "Uploaded theme ZIP '{$result['slug']}'.");

        return redirect()
            ->route('admin.themes.index')
            ->with('success', __('cms.studio.theme_uploaded', ['theme' => $result['slug']]));
    }

    public function editor(Request $request, string $slug): View
    {
        $theme = ThemeManager::find($slug);
        abort_unless($theme !== null, 404);

        $files = ThemeManager::listEditableFiles($slug);
        $selectedFile = (string) $request->query('file', $files[0] ?? 'templates/home.html');
        if (! in_array($selectedFile, $files, true) && $files !== []) {
            $selectedFile = $files[0];
        }

        $fullPath = $theme['path'].'/'.$selectedFile;
        $content = File::isFile($fullPath) ? (string) File::get($fullPath) : '';

        $revisions = Revision::query()
            ->where('resource_type', Revision::TYPE_THEME_FILE)
            ->where('resource_key', $slug.':'.$selectedFile)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.themes.editor', [
            'theme' => $theme,
            'files' => $files,
            'selectedFile' => $selectedFile,
            'content' => $content,
            'templateWarnings' => ThemeTemplateCheck::forFile($selectedFile, $content),
            'revisions' => $revisions,
            'readOnly' => ThemeManager::isBuiltIn($slug),
        ]);
    }

    public function saveFile(Request $request, string $slug): RedirectResponse
    {
        $theme = ThemeManager::find($slug);
        abort_unless($theme !== null, 404);

        if (ThemeManager::isBuiltIn($slug)) {
            return back()->withErrors(['theme' => __('cms.studio.built_in_read_only')]);
        }

        $validated = $request->validate([
            'file' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:250000'],
        ]);

        $relFile = ltrim(str_replace('\\', '/', $validated['file']), '/');
        $editableFiles = ThemeManager::listEditableFiles($slug);
        if (! in_array($relFile, $editableFiles, true)) {
            return back()->withErrors(['file' => __('cms.studio.file_not_editable')]);
        }

        // Security & Syntax Auto-Validator BEFORE saving!
        $errors = ExtensionSecurityScanner::validateSingleFile('theme', $relFile, $validated['content']);
        if ($errors !== []) {
            return back()->withInput()->withErrors(['content' => $errors]);
        }

        $fullPath = $theme['path'].'/'.$relFile;
        $lock = ExtensionReplacer::lock('theme', $slug);
        $previous = File::isFile($fullPath) ? (string) File::get($fullPath) : '';

        if ($previous !== $validated['content']) {
            Revision::record(
                Revision::TYPE_THEME_FILE,
                $slug.':'.$relFile,
                __('cms.revisions.label_theme_file', ['slug' => $slug, 'file' => $relFile]),
                [
                    'slug' => $slug,
                    'file' => $relFile,
                    'content' => $previous,
                ],
                $request->user()?->id,
                (int) config('cms.max_revisions', 20)
            );
        }

        ExtensionReplacer::putFile($fullPath, $validated['content']);

        if (str_starts_with($relFile, 'assets/')) {
            ThemeManager::syncAssetsToPublic($slug);
        }

        return redirect()
            ->route('admin.themes.editor', ['slug' => $slug, 'file' => $relFile])
            ->with('success', __('cms.studio.file_saved', ['file' => $relFile]));
    }

    public function destroy(string $slug): RedirectResponse
    {
        if (ThemeManager::isBuiltIn($slug)) {
            return back()->withErrors(['theme' => __('cms.studio.cannot_delete_built_in')]);
        }

        if ($slug === Cms::activeTheme()) {
            return back()->withErrors(['theme' => __('cms.studio.cannot_delete_active')]);
        }

        $dir = ExtensionSlug::directory(ThemeManager::themesPath(), $slug);
        if ($dir === null) {
            abort(404);
        }
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }
        ExtensionReplacer::forget('theme', $slug);

        foreach ([public_path('theme-assets'), public_path('themes')] as $publicBase) {
            $publicDir = ExtensionSlug::directory($publicBase, $slug);
            if ($publicDir !== null && File::isDirectory($publicDir)) {
                File::deleteDirectory($publicDir);
            }
        }

        return redirect()
            ->route('admin.themes.index')
            ->with('success', __('cms.studio.theme_deleted', ['theme' => $slug]));
    }

    /**
     * Saves the whole current design (colours, fonts, layout, footer) as a version before a change,
     * so any change can be undone, even on a site that never changed its colours.
     */
    private function keepDesignVersion(Request $request, string $slug, string $labelKey): void
    {
        Revision::record(
            Revision::TYPE_THEME_TOKENS,
            $slug,
            __('cms.revisions.'.$labelKey, ['theme' => $slug]),
            ThemeManager::designSnapshot($slug),
            $request->user()?->id,
            (int) config('cms.max_revisions', 20)
        );
    }
}
