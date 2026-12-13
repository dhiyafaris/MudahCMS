<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Support\ExtensionReplacer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Confirming, cancelling and undoing the replacement of an installed theme or add-on by an uploaded ZIP.
 */
class ExtensionReplaceController extends Controller
{
    public function confirm(Request $request, string $kind): RedirectResponse
    {
        $name = (string) (ExtensionReplacer::pending($kind)['name'] ?? '');

        try {
            $slug = ExtensionReplacer::confirm($kind);
        } catch (RuntimeException $e) {
            return $this->index($kind)->withErrors(['replace' => $e->getMessage()]);
        }

        SecurityLog::record("{$kind}_replaced", 'warning', $request->user(), $request->user()?->email, "Replaced {$kind} '{$slug}' from an uploaded ZIP (previous version kept).");

        return $this->index($kind)->with('success', __('cms.studio.replace_done', ['name' => $name ?: $slug]));
    }

    public function cancel(string $kind): RedirectResponse
    {
        ExtensionReplacer::cancel($kind);

        return $this->index($kind)->with('success', __('cms.studio.replace_cancelled'));
    }

    public function restore(Request $request, string $kind, string $slug): RedirectResponse
    {
        try {
            ExtensionReplacer::restore($kind, $slug);
        } catch (RuntimeException $e) {
            return $this->index($kind)->withErrors(['restore' => $e->getMessage()]);
        }

        SecurityLog::record("{$kind}_restored", 'warning', $request->user(), $request->user()?->email, "Restored the previous version of {$kind} '{$slug}'.");

        return $this->index($kind)->with('success', __('cms.studio.restore_done', ['name' => $slug]));
    }

    private function index(string $kind): RedirectResponse
    {
        return redirect()->route($kind === 'theme' ? 'admin.themes.index' : 'admin.addons.index');
    }
}
