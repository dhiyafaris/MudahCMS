<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GalleryItem;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GalleryController extends Controller
{
    public function index(Request $request): View
    {
        $category = trim((string) $request->query('category', ''));

        $items = GalleryItem::query()
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(18)
            ->withQueryString();

        $categories = GalleryItem::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();

        return view('admin.gallery.index', [
            'items' => $items,
            'categories' => $categories,
            'selectedCategory' => $category,
            'gallerySettings' => Cms::gallerySettings(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        Cms::saveGallerySettings([
            'gallery_columns' => $request->input('gallery_columns', 3),
            'gallery_aspect_ratio' => $request->input('gallery_aspect_ratio', '4/3'),
            'gallery_gap' => $request->input('gallery_gap', 'normal'),
            'gallery_card_style' => $request->input('gallery_card_style', 'bordered'),
            'gallery_sort' => $request->input('gallery_sort', 'manual'),
            'gallery_show_filters' => $request->boolean('gallery_show_filters'),
            'gallery_show_title' => $request->boolean('gallery_show_title'),
            'gallery_show_category' => $request->boolean('gallery_show_category'),
            'gallery_show_caption' => $request->boolean('gallery_show_caption'),
            'gallery_hover_zoom' => $request->boolean('gallery_hover_zoom'),
            'gallery_enable_lightbox' => $request->boolean('gallery_enable_lightbox'),
        ]);

        return redirect()
            ->route('admin.gallery.index')
            ->with('success', __('cms.gallery.settings_saved'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateItem($request);
        $data['is_published'] = $request->boolean('is_published', true);

        GalleryItem::create($data);

        return redirect()
            ->route('admin.gallery.index')
            ->with('success', __('cms.gallery.created'));
    }

    public function update(Request $request, GalleryItem $galleryItem): RedirectResponse
    {
        $data = $this->validateItem($request);
        $data['is_published'] = $request->boolean('is_published', false);

        $galleryItem->update($data);

        return redirect()
            ->route('admin.gallery.index')
            ->with('success', __('cms.gallery.updated'));
    }

    public function destroy(GalleryItem $galleryItem): RedirectResponse
    {
        $galleryItem->delete();

        return redirect()
            ->route('admin.gallery.index')
            ->with('success', __('cms.gallery.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'image_url' => ['required', 'string', 'max:500'],
            'caption' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $validated['image_url'] = HtmlSanitizer::sanitizeImageUrl($validated['image_url']);
        // An address the cleaner throws away (javascript:, a typo) would save an item with no picture.
        if ($validated['image_url'] === '') {
            throw ValidationException::withMessages(['image_url' => __('cms.gallery.image_invalid')]);
        }
        $validated['category'] = trim((string) ($validated['category'] ?? '')) ?: null;
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        return $validated;
    }
}
