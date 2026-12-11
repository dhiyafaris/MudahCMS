<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Revision;
use App\Support\Cms;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\PageBuilder\SectionRenderer;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageBuilderController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        if (! $this->hasBuilderSchema()) {
            return $this->redirectMissingMigration($request);
        }

        $page = $this->findOrCreateHomePage($request->user()?->id);

        return redirect()->route('admin.builder.edit', $page);
    }

    public function edit(Request $request, Page $page): View|RedirectResponse
    {
        if (! $this->hasBuilderSchema()) {
            return $this->redirectMissingMigration($request);
        }

        $sections = $page->sections();
        if ($sections === []) {
            $sections = $this->defaultSectionsFor($page);
        }

        $structureLocked = $this->isStructureLockedFor($request);

        $allPages = Page::query()
            ->orderByDesc('is_home')
            ->orderBy('nav_order')
            ->orderBy('title')
            ->get(['id', 'title', 'slug', 'is_home', 'status']);

        $linkTargets = [
            ['label' => 'Home (/)', 'url' => '/'],
        ];
        foreach ($allPages as $p) {
            if ($p->is_home) {
                continue;
            }
            $linkTargets[] = [
                'label' => 'Page: '.$p->title.' (/'.$p->slug.')',
                'url' => '/'.$p->slug,
            ];
        }
        if (Cms::moduleEnabled('blog')) {
            $linkTargets[] = ['label' => Cms::blogLabel().' (/'.Cms::blogSlug().')', 'url' => '/'.Cms::blogSlug()];
        }
        $linkTargets[] = ['label' => 'Section: #contact (Contact Form)', 'url' => '#contact'];
        $linkTargets[] = ['label' => 'Section: #features (Features)', 'url' => '#features'];
        $linkTargets[] = ['label' => 'Section: #pricing (Pricing)', 'url' => '#pricing'];
        $linkTargets[] = ['label' => 'Section: #shop-catalog (Products Shop)', 'url' => '#shop-catalog'];

        return view('admin.builder.edit', [
            'page' => $page,
            'sections' => $sections,
            'catalog' => SectionCatalog::definitions(),
            'allPages' => $allPages,
            'linkTargets' => $linkTargets,
            'structureLocked' => $structureLocked,
            'modes' => SiteMode::all(),
        ]);
    }

    public function createPage(Request $request): RedirectResponse
    {
        if (! $this->hasBuilderSchema()) {
            return $this->redirectMissingMigration($request);
        }

        if ($this->isStructureLockedFor($request)) {
            abort(403, __('cms.builder.structure_locked_msg'));
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'blueprint' => ['nullable', 'string', 'max:40'],
        ]);

        $blueprint = (string) ($validated['blueprint'] ?? 'blank');
        $sections = SectionCatalog::blueprint($blueprint);
        $this->ensureModulesEnabledForSections($sections);
        if (SiteMode::exists($blueprint)) {
            SiteMode::seedSampleDataForMode($blueprint);
        }

        $createData = [
            'title' => $validated['title'],
            'slug' => Page::generateUniqueSlug($validated['title']),
            'body' => '',
            'sections_json' => json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => true,
            'is_home' => false,
            'nav_order' => (int) Page::max('nav_order') + 1,
            'author_id' => $request->user()?->id,
        ];
        if (Schema::hasColumn('pages', 'hide_header') && Schema::hasColumn('pages', 'hide_footer')) {
            $hideChrome = $blueprint === SiteMode::MODE_LINK_IN_BIO;
            $createData['hide_header'] = $hideChrome;
            $createData['hide_footer'] = $hideChrome;
        }

        $page = Page::create($createData);

        return redirect()->route('admin.builder.edit', $page);
    }

    public function preview(Request $request, Page $page): Response
    {
        if (! $this->hasBuilderSchema()) {
            return response('Please run Database Updates in Admin -> System first.', 409);
        }

        $rawSections = $request->input('sections', []);
        if (! is_array($rawSections)) {
            $rawSections = [];
        }

        $sections = SectionCatalog::sanitizeSections($rawSections);
        if ($this->isStructureLockedFor($request)) {
            $baseline = $page->hasSections() ? $page->sections() : $this->defaultSectionsFor($page);
            $sections = SectionCatalog::mergeContentOnly($baseline, $sections);
        }

        $hideHeader = $request->has('hide_header')
            ? $request->boolean('hide_header')
            : (bool) ($page->hide_header ?? false);
        $hideFooter = $request->has('hide_footer')
            ? $request->boolean('hide_footer')
            : (bool) ($page->hide_footer ?? false);

        $sectionsHtml = SectionRenderer::render($sections, true);
        $html = ThemeManager::renderBuiltPage($sectionsHtml, [
            'meta_title' => $page->title.' — '.Cms::setting('site_title', 'Website'),
            'meta_description' => (string) ($page->meta_description ?? ''),
            'hide_header' => $hideHeader,
            'hide_footer' => $hideFooter,
        ], true);

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function save(Request $request, Page $page): JsonResponse
    {
        if (! $this->hasBuilderSchema()) {
            return response()->json([
                'ok' => false,
                'message' => 'Database update required. Open System & Backup -> Run Database Updates first.',
            ], 409);
        }

        $reserved = config('cms.reserved_slugs', []);
        $isHome = (bool) $page->is_home;
        $structureLocked = $this->isStructureLockedFor($request);

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in([Page::STATUS_DRAFT, Page::STATUS_PUBLISHED])],
            'show_in_nav' => ['nullable', 'boolean'],
            'hide_header' => ['nullable', 'boolean'],
            'hide_footer' => ['nullable', 'boolean'],
            'nav_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'sections' => ['required', 'array'],
        ];

        if (! $isHome && ! $structureLocked) {
            $rawSlug = Str::slug((string) $request->input('slug', $page->slug));
            $request->merge(['slug' => $rawSlug]);
            $rules['slug'] = [
                'nullable',
                'string',
                'max:255',
                Rule::notIn($reserved),
                Rule::unique('pages', 'slug')->ignore($page->id),
            ];
        }

        $validated = $request->validate($rules);

        $sanitizedSections = SectionCatalog::sanitizeSections($validated['sections']);
        if ($structureLocked) {
            $baseline = $page->hasSections() ? $page->sections() : $this->defaultSectionsFor($page);
            $sanitizedSections = SectionCatalog::mergeContentOnly($baseline, $sanitizedSections);
        }

        // Record revision snapshot before overwriting
        Revision::record(
            Revision::TYPE_PAGE,
            (string) $page->id,
            'Builder: '.$page->title,
            [
                'title' => $page->title,
                'slug' => $page->slug,
                'body' => $page->body,
                'sections_json' => $page->sections_json,
                'featured_image' => $page->featured_image,
                'status' => $page->status,
                'show_in_nav' => $page->show_in_nav,
                'nav_order' => $page->nav_order,
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
            ],
            $request->user()?->id,
            (int) config('cms.max_revisions', 20)
        );

        $updateData = [
            'title' => $validated['title'],
            'status' => $validated['status'],
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
            'sections_json' => json_encode($sanitizedSections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];

        if (! $structureLocked && Schema::hasColumn('pages', 'hide_header') && Schema::hasColumn('pages', 'hide_footer')) {
            if (array_key_exists('hide_header', $validated)) {
                $updateData['hide_header'] = (bool) $validated['hide_header'];
            }
            if (array_key_exists('hide_footer', $validated)) {
                $updateData['hide_footer'] = (bool) $validated['hide_footer'];
            }
        }

        if (! $isHome && ! $structureLocked) {
            $updateData['slug'] = ! empty($validated['slug'])
                ? Page::generateUniqueSlug($validated['slug'], $page->id)
                : $page->slug;
            $updateData['show_in_nav'] = (bool) ($validated['show_in_nav'] ?? $page->show_in_nav);
            $updateData['nav_order'] = (int) ($validated['nav_order'] ?? $page->nav_order);
        }

        $page->update($updateData);
        $this->ensureModulesEnabledForSections($sanitizedSections);

        return response()->json([
            'ok' => true,
            'message' => __('cms.builder.saved_toast'),
            'public_url' => $page->publicUrl(),
            'sections' => $sanitizedSections,
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'status' => $page->status,
                'is_home' => $page->is_home,
                'hide_header' => (bool) ($page->hide_header ?? false),
                'hide_footer' => (bool) ($page->hide_footer ?? false),
            ],
        ]);
    }

    public function applyBlueprint(Request $request, Page $page): JsonResponse
    {
        if (! $this->hasBuilderSchema()) {
            return response()->json(['ok' => false, 'message' => 'Database update required first.'], 409);
        }

        if ($this->isStructureLockedFor($request)) {
            return response()->json(['ok' => false, 'message' => __('cms.builder.structure_locked_msg')], 403);
        }

        $validated = $request->validate([
            'blueprint' => ['required', 'string', 'max:40'],
        ]);

        $blueprint = (string) $validated['blueprint'];
        $sections = SectionCatalog::blueprint($blueprint);
        $this->ensureModulesEnabledForSections($sections);
        if (SiteMode::exists($blueprint)) {
            SiteMode::seedSampleDataForMode($blueprint);
        }

        $recommendHideChrome = $blueprint === SiteMode::MODE_LINK_IN_BIO;

        return response()->json([
            'ok' => true,
            'sections' => $sections,
            'hide_header' => $recommendHideChrome,
            'hide_footer' => $recommendHideChrome,
        ]);
    }

    /**
     * Auto-enable matching Admin modules whenever a page uses Products, Gallery, Bio Links, or Latest News.
     *
     * @param  list<array<string, mixed>>  $sections
     */
    private function ensureModulesEnabledForSections(array $sections): void
    {
        $map = [
            'products' => 'shop',
            'gallery' => 'gallery',
            'link_list' => 'bio_links',
            'latest_news' => 'blog',
        ];

        $changed = false;
        foreach ($sections as $sec) {
            $type = (string) ($sec['type'] ?? '');
            if (isset($map[$type]) && ! Cms::moduleEnabled($map[$type])) {
                Cms::setSetting('module_'.$map[$type], '1', 'modules');
                $changed = true;
            }
        }

        if ($changed) {
            Cms::flushMemoryCache();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultSectionsFor(Page $page): array
    {
        if ($page->is_home) {
            return SectionCatalog::blueprint(SiteMode::current());
        }

        return [
            SectionCatalog::make('heading', [
                'title' => $page->title,
                'subtitle' => '',
                'align' => 'center',
                'bg' => 'tint',
                'padding' => 'compact',
            ]),
            SectionCatalog::make('richtext', [
                'title' => '',
                'body' => $page->body ?: '<p>Start writing or click + Add to insert sections.</p>',
            ]),
        ];
    }

    private function hasBuilderSchema(): bool
    {
        return Schema::hasColumn('pages', 'sections_json') && Schema::hasColumn('pages', 'is_home');
    }

    private function redirectMissingMigration(Request $request): RedirectResponse
    {
        $target = $request->user()?->isSuperAdmin() ? 'admin.system.index' : 'admin.dashboard';

        return redirect()
            ->route($target)
            ->withErrors(['migrate' => 'Please click "Run Database Updates" in System & Backup before opening Visual Page Builder.']);
    }

    private function findOrCreateHomePage(?int $userId): Page
    {
        $existing = Page::query()->where('is_home', true)->first();
        if ($existing) {
            return $existing;
        }

        $sections = SectionCatalog::blueprint(SiteMode::current());

        return Page::create([
            'title' => 'Home',
            'slug' => 'home-'.Str::lower(Str::random(5)),
            'body' => '',
            'sections_json' => json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => false,
            'is_home' => true,
            'nav_order' => 0,
            'author_id' => $userId,
        ]);
    }

    private function isStructureLockedFor(Request $request): bool
    {
        $user = $request->user();
        if (! $user || $user->isSuperAdmin()) {
            return false;
        }

        return Cms::setting('lock_section_structure', '0') === '1';
    }
}
