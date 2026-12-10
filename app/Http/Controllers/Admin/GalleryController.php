<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GalleryItem;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);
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
        $validated['category'] = trim((string) ($validated['category'] ?? '')) ?: null;
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);

        return $validated;
    }
}
