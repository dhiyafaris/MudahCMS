<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Product;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\PageBuilder\BuilderPolicy;
use App\Support\ThemeManager;
use App\Support\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = cms_query('q');
        $category = cms_query('category');

        $products = Product::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $categories = Product::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();

        return view('admin.products.index', [
            'products' => $products,
            'categories' => $categories,
            'search' => $search,
            'selectedCategory' => $category,
            'currency' => (string) Cms::setting('shop_currency', 'RM'),
            'shownOn' => $this->whereProductsShow(),
            'structureLocked' => BuilderPolicy::isStructureLockedFor($request->user()),
        ]);
    }

    /**
     * The pages that show the products, public ones first. Null when there is nothing to say: the shop
     * is off, or no product is active.
     *
     * @return list<array{title: string, url: string, live: bool}>|null
     */
    private function whereProductsShow(): ?array
    {
        if (! Cms::moduleEnabled('shop') || ! Schema::hasColumn('pages', 'is_home') || ! Product::query()->active()->exists()) {
            return null;
        }

        $pages = Page::query()
            ->where('sections_json', 'like', '%products%')
            ->orderByDesc('is_home')
            ->orderBy('title')
            ->get(['id', 'title', 'slug', 'status', 'is_home', 'sections_json'])
            ->filter(fn (Page $page) => in_array('products', array_column($page->sections(), 'type'), true))
            ->map(fn (Page $page) => [
                'title' => $page->title,
                'url' => $page->isPublished() ? $page->publicUrl() : route('admin.builder.edit', $page),
                'live' => $page->isPublished(),
            ]);

        // Without a public homepage from the Page Builder, visitors get the theme's own, which may list the products.
        $home = Page::home();
        if (! ($home?->isPublished() && $home->hasSections()) && ThemeManager::homeListsProducts()) {
            $pages->prepend(['title' => __('cms.products.theme_home'), 'url' => route('home'), 'live' => true]);
        }

        return $pages->sortByDesc('live')->values()->all();
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product([
                'stock_status' => Product::STOCK_IN_STOCK,
                'is_active' => true,
                'sort_order' => 0,
            ]),
            'isEdit' => false,
            'currency' => (string) Cms::setting('shop_currency', 'RM'),
            'categories' => Product::query()->whereNotNull('category')->distinct()->pluck('category')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProduct($request);
        // The address is chosen and used in one go, so two products saved at once can't get the same one.
        $product = DB::transaction(fn (): Product => Product::create(['slug' => Product::generateUniqueSlug($data['slug'] ?: $data['name'])] + $data), 3);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', __('cms.products.created'));
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product,
            'isEdit' => true,
            'currency' => (string) Cms::setting('shop_currency', 'RM'),
            'categories' => Product::query()->whereNotNull('category')->distinct()->pluck('category')->all(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        if ($product->trashed_at) {
            Trash::refuseSave($request, $product);
        }
        $data = $this->validateProduct($request, $product);

        $saved = $product->saveUnlessChanged($request, fn (Product $current) => $this->saveChanges($request, $current, $data));
        if (! $saved) {
            return back()->withInput()->withErrors(['edit_version' => __('cms.common.edit_clash_no_history')]);
        }

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', __('cms.products.updated'));
    }

    /** @param  array<string, mixed>  $data */
    private function saveChanges(Request $request, Product $product, array $data): void
    {
        // Orders may have changed the stock since the form was opened: a quantity or status the
        // owner didn't touch is left alone, not saved back as it was.
        $untouched = fn (string $field): bool => $request->has($field.'_was')
            && (string) $data[$field] === (string) $request->input($field.'_was');
        $sameQty = $untouched('stock_qty');
        $sameStatus = $untouched('stock_status');

        // Typing a new quantity for a product that ran out puts it back on sale, also when it ran out
        // while the form was open. One marked "Out of Stock" by hand, with stock left or with no count
        // at all, stays that way.
        if (! $sameQty && $product->stock_qty === 0 && (int) $data['stock_qty'] > 0
            && $product->stock_status === Product::STOCK_OUT_OF_STOCK
            && ($sameStatus || $data['stock_status'] === Product::STOCK_OUT_OF_STOCK)) {
            $data['stock_status'] = Product::stockStatusFor((int) $data['stock_qty']);
            $sameStatus = false;
        }
        if ($sameQty) {
            unset($data['stock_qty']);
        }
        if ($sameStatus) {
            unset($data['stock_status']);
        }

        $product->update(['slug' => Product::generateUniqueSlug($data['slug'] ?: $data['name'], $product->id)] + $data);
    }

    public function toggle(Product $product): RedirectResponse
    {
        $product->update(['is_active' => ! $product->is_active]);

        return redirect()
            ->route('admin.products.index')
            ->with('success', __('cms.products.updated'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        if (! Product::trashReady()) {
            return back()->withErrors(['trash' => __('cms.trash.needs_update')]);
        }
        $product->moveToTrash();

        return redirect()
            ->route('admin.products.index')
            ->with('success', __('cms.trash.moved', ['days' => Product::TRASH_DAYS]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:80'],
            // At most 2 decimals, so "1.005" is refused instead of being silently rounded.
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'compare_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'short_description' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:5000'],
            'stock_status' => ['required', Rule::in([
                Product::STOCK_IN_STOCK,
                Product::STOCK_LOW_STOCK,
                Product::STOCK_OUT_OF_STOCK,
            ])],
            'stock_qty' => ['nullable', 'integer', 'min:0', 'max:999999'],
            // What the form showed when it was opened (see update()).
            'stock_qty_was' => ['nullable', 'string', 'max:20'],
            'stock_status_was' => ['nullable', 'string', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return [
            'name' => trim($validated['name']),
            'slug' => trim((string) ($validated['slug'] ?? '')),
            'category' => trim((string) ($validated['category'] ?? '')) ?: null,
            'price_sen' => (int) round(((float) $validated['price']) * 100),
            'compare_price_sen' => isset($validated['compare_price']) && $validated['compare_price'] !== '' && $validated['compare_price'] !== null
                ? (int) round(((float) $validated['compare_price']) * 100)
                : null,
            'image_url' => HtmlSanitizer::sanitizeImageUrl($validated['image_url'] ?? '') ?: null,
            'short_description' => trim((string) ($validated['short_description'] ?? '')) ?: null,
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'stock_status' => $validated['stock_status'],
            'stock_qty' => $validated['stock_qty'] ?? null,
            // Unticked boxes are not sent at all, so a missing field means "off".
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }
}
