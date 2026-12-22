<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BioLink;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BioLinkController extends Controller
{
    public function index(): View
    {
        return view('admin.bio-links.index', [
            'links' => BioLink::query()->orderBy('sort_order')->orderBy('id')->get(),
            // Set when an edit was refused: that link's form opens again with what was typed.
            'editingId' => (int) old('editing'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateLink($request);
        $data['is_active'] = $request->boolean('is_active', true);

        BioLink::create($data);

        return redirect()
            ->route('admin.bio-links.index')
            ->with('success', __('cms.bio_links.created'));
    }

    public function update(Request $request, BioLink $bioLink): RedirectResponse
    {
        $data = $this->validateLink($request);
        $data['is_active'] = $request->boolean('is_active', false);

        $bioLink->update($data);

        return redirect()
            ->route('admin.bio-links.index')
            ->with('success', __('cms.bio_links.updated'));
    }

    public function toggle(BioLink $bioLink): RedirectResponse
    {
        $bioLink->update(['is_active' => ! $bioLink->is_active]);

        return redirect()
            ->route('admin.bio-links.index')
            ->with('success', __('cms.bio_links.updated'));
    }

    public function destroy(BioLink $bioLink): RedirectResponse
    {
        $bioLink->delete();

        return redirect()
            ->route('admin.bio-links.index')
            ->with('success', __('cms.bio_links.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateLink(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'url' => ['required', 'string', 'max:500', function (string $attr, mixed $value, \Closure $fail) {
                if (HtmlSanitizer::sanitizeLinkUrl((string) $value) === '' || str_starts_with(trim((string) $value), '#')) {
                    $fail(__('cms.bio_links.url_invalid'));
                }
            }],
            'subtitle' => ['nullable', 'string', 'max:180'],
            'icon' => ['nullable', 'string', 'max:20'],
            'button_style' => ['required', Rule::in([
                BioLink::STYLE_DEFAULT,
                BioLink::STYLE_HIGHLIGHT,
                BioLink::STYLE_OUTLINE,
            ])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        return $validated;
    }
}
