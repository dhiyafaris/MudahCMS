<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AddonState;
use App\Models\Revision;
use App\Support\AddonManager;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AddonStudioController extends Controller
{
    /**
     * Accessible to both Client/Editor (Toggle & Settings) and Super Admin (Code, Create, Upload, Delete).
     */
    public function index(): View
    {
        return view('admin.addons.index', [
            'addons' => AddonManager::all(),
            'allowedSlots' => ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS,
            'slotOptions' => AddonManager::slotOptions(),
        ]);
    }

    public function toggle(Request $request, string $slug): RedirectResponse
    {
        $addon = AddonManager::find($slug);
        abort_unless($addon !== null, 404);

        $enable = ! $addon['is_enabled'];
        $res = AddonManager::setEnabled($slug, $enable);

        if (! $res['ok']) {
            return back()->withErrors(['addon' => $res['errors']]);
        }

        return redirect()
            ->route('admin.addons.index')
            ->with('success', $enable
                ? __('cms.studio.addon_enabled', ['addon' => $addon['name']])
                : __('cms.studio.addon_disabled', ['addon' => $addon['name']]));
    }

    public function settings(string $slug): View
    {
        $addon = AddonManager::find($slug);
        abort_unless($addon !== null, 404);

        return view('admin.addons.settings', [
            'addon' => $addon,
            'formFields' => AddonManager::resolveFormFields($addon),
            'hasCustomFormFields' => ! empty($addon['config']['custom_fields']),
            'slotOptions' => AddonManager::slotOptions(),
        ]);
    }

    public function updateSettings(Request $request, string $slug): RedirectResponse
    {
        $addon = AddonManager::find($slug);
        abort_unless($addon !== null, 404);

        // Super Admin ONLY: allow changing display placement slot directly without editing addon.json
        if ($request->user()?->isSuperAdmin() && $request->filled('addon_slot')) {
            $request->validate([
                'addon_slot' => ['required', Rule::in(ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS)],
            ]);
            $slotRes = AddonManager::updatePrimarySlot($slug, (string) $request->input('addon_slot'));
            if (! $slotRes['ok']) {
                return back()->withInput()->withErrors(['addon_slot' => $slotRes['errors']]);
            }
        }

        $resetFields = $request->boolean('reset_form_fields', false);
        $customFields = null;

        if (! $resetFields && $request->has('form_fields_present')) {
            $rawLabels = (array) $request->input('ff_label', []);
            $rawKeys = (array) $request->input('ff_key', []);
            $rawTypes = (array) $request->input('ff_type', []);
            $rawPlaceholders = (array) $request->input('ff_placeholder', []);
            $rawOptions = (array) $request->input('ff_options', []);
            $rawRequired = (array) $request->input('ff_required', []);

            $customFields = [];
            foreach ($rawLabels as $idx => $label) {
                $customFields[] = [
                    'key' => (string) ($rawKeys[$idx] ?? ''),
                    'label' => (string) $label,
                    'type' => (string) ($rawTypes[$idx] ?? 'text'),
                    'placeholder' => (string) ($rawPlaceholders[$idx] ?? ''),
                    'options' => (string) ($rawOptions[$idx] ?? ''),
                    'required' => ! empty($rawRequired[$idx]),
                ];
            }
        }

        AddonManager::saveConfig($slug, $request->input('config', []), $customFields, $resetFields);

        return redirect()
            ->route('admin.addons.settings', $slug)
            ->with('success', $resetFields ? __('cms.forms.fields_reset_success') : __('cms.studio.addon_settings_saved'));
    }

    /**
     * Super Admin ONLY: Scaffold a new safe Zero-PHP, Zero-JS Add-on.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'slot' => ['required', Rule::in(ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $res = AddonManager::scaffold(
            $validated['slug'],
            $validated['name'],
            $validated['slot'],
            (string) ($validated['description'] ?? '')
        );

        if (! $res['ok']) {
            return back()->withInput()->withErrors(['slug' => $res['error'] ?? 'Could not create add-on.']);
        }

        return redirect()
            ->route('admin.addons.editor', $res['slug'])
            ->with('success', __('cms.studio.addon_created', ['addon' => $res['slug']]));
    }

    /**
     * Super Admin ONLY: Upload & Security-Scan an Add-on ZIP archive.
     */
    public function uploadZip(Request $request): RedirectResponse
    {
        $request->validate([
            'addon_zip' => ['required', 'file', 'mimes:zip', 'max:5120'],
        ]);

        $zipFile = $request->file('addon_zip');
        $result = ExtensionSecurityScanner::stageAndValidateZip($zipFile->getRealPath(), 'addon');

        if (! $result['valid'] || ! $result['staging_dir'] || ! $result['slug']) {
            return back()->withErrors(['addon_zip' => $result['errors']]);
        }

        // Same name as an installed addon: wait for the Super Admin to compare versions and confirm.
        if (ExtensionReplacer::exists('addon', $result['slug'])) {
            ExtensionReplacer::hold('addon', $result['slug'], $result['staging_dir'], $result['manifest'] ?? []);

            return redirect()->route('admin.addons.index');
        }

        try {
            ExtensionReplacer::install('addon', $result['slug'], $result['staging_dir']);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['addon_zip' => $e->getMessage()]);
        }
        AddonManager::flushCache();

        return redirect()
            ->route('admin.addons.index')
            ->with('success', __('cms.studio.addon_uploaded', ['addon' => $result['slug']]));
    }

    /**
     * Super Admin ONLY: In-browser validated editor for addon.json, template.html, style.css.
     */
    public function editor(Request $request, string $slug): View
    {
        $addon = AddonManager::find($slug);
        abort_unless($addon !== null, 404);

        $files = ['template.html', 'style.css', 'addon.json'];
        $selectedFile = (string) $request->query('file', 'template.html');
        if (! in_array($selectedFile, $files, true)) {
            $selectedFile = 'template.html';
        }

        $fullPath = $addon['path'].'/'.$selectedFile;
        $content = File::isFile($fullPath) ? (string) File::get($fullPath) : '';

        return view('admin.addons.editor', [
            'addon' => $addon,
            'files' => $files,
            'selectedFile' => $selectedFile,
            'content' => $content,
        ]);
    }

    public function saveFile(Request $request, string $slug): RedirectResponse
    {
        $addon = AddonManager::find($slug);
        abort_unless($addon !== null, 404);

        $validated = $request->validate([
            'file' => ['required', Rule::in(['template.html', 'style.css', 'addon.json'])],
            'content' => ['required', 'string', 'max:150000'],
        ]);

        // Strict Zero-PHP & Zero-JS scan BEFORE writing!
        $errors = ExtensionSecurityScanner::validateSingleFile('addon', $validated['file'], $validated['content']);
        if ($errors !== []) {
            return back()->withInput()->withErrors(['content' => $errors]);
        }

        $lock = ExtensionReplacer::lock('addon', $slug);
        $fullPath = $addon['path'].'/'.$validated['file'];
        $previous = File::isFile($fullPath) ? (string) File::get($fullPath) : '';
        if ($previous !== $validated['content']) {
            Revision::record(
                Revision::TYPE_ADDON_FILE,
                $slug.':'.$validated['file'],
                __('cms.revisions.label_addon_file', ['slug' => $slug, 'file' => $validated['file']]),
                ['slug' => $slug, 'file' => $validated['file'], 'content' => $previous],
                $request->user()?->id,
                (int) config('cms.max_revisions', 20)
            );
        }
        ExtensionReplacer::putFile($fullPath, $validated['content']);
        AddonManager::flushCache();

        return redirect()
            ->route('admin.addons.editor', ['slug' => $slug, 'file' => $validated['file']])
            ->with('success', __('cms.studio.file_saved', ['file' => $validated['file']]));
    }

    public function destroy(string $slug): RedirectResponse
    {
        $dir = ExtensionSlug::directory(AddonManager::addonsPath(), $slug);
        if ($dir === null) {
            abort(404);
        }
        if (File::isDirectory($dir)) {
            File::deleteDirectory($dir);
        }

        ExtensionReplacer::forget('addon', $slug);

        AddonState::where('slug', $slug)->delete();
        AddonManager::flushCache();

        return redirect()
            ->route('admin.addons.index')
            ->with('success', __('cms.studio.addon_deleted', ['addon' => $slug]));
    }
}
