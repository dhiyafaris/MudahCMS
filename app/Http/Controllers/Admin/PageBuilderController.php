<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Revision;
use App\Support\Cms;
use App\Support\PageBuilder\BuilderPolicy;
use App\Support\PageBuilder\SectionCatalog;
use App\Support\PageBuilder\SectionRenderer;
use App\Support\Security\Csp;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use App\Support\Trash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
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
            ['label' => __('cms.builder.link_home'), 'url' => '/'],
        ];
        foreach ($allPages as $p) {
            if ($p->is_home) {
                continue;
            }
            $linkTargets[] = [
                'label' => __('cms.builder.link_page', ['title' => $p->title, 'slug' => $p->slug]),
                'url' => '/'.$p->slug,
            ];
        }
        if (Cms::moduleEnabled('blog')) {
            $linkTargets[] = ['label' => Cms::blogLabel().' (/'.Cms::blogSlug().')', 'url' => '/'.Cms::blogSlug()];
        }
        $linkTargets[] = ['label' => __('cms.builder.link_section', ['anchor' => 'contact', 'name' => __('cms.builder.link_contact')]), 'url' => '#contact'];
        $linkTargets[] = ['label' => __('cms.builder.link_section', ['anchor' => 'features', 'name' => __('cms.builder.link_features')]), 'url' => '#features'];
        $linkTargets[] = ['label' => __('cms.builder.link_section', ['anchor' => 'pricing', 'name' => __('cms.builder.link_pricing')]), 'url' => '#pricing'];
        $linkTargets[] = ['label' => __('cms.builder.link_section', ['anchor' => 'shop-catalog', 'name' => __('cms.builder.link_shop')]), 'url' => '#shop-catalog'];

        return view('admin.builder.edit', [
            'page' => $page,
            'sections' => $sections,
            'catalog' => $this->translatedCatalog(),
            'allPages' => $allPages,
            'linkTargets' => $linkTargets,
            'structureLocked' => $structureLocked,
            'modes' => SiteMode::all(),
            'starter' => BuilderPolicy::addsSampleData($request->user(), cms_query('starter')) ? cms_query('starter') : '',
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

        $createData = [
            'title' => $validated['title'],
            'body' => '',
            'sections_json' => json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            // Starter text is not for visitors yet: the owner switches the page to Live when it is ready.
            'status' => Page::STATUS_DRAFT,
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

        // The address is chosen and used in one go, so two pages made at once can't get the same one.
        $page = DB::transaction(fn (): Page => Page::create(['slug' => Page::generateUniqueSlug($validated['title'])] + $createData), 3);

        return redirect()->route('admin.builder.edit', ['page' => $page, 'starter' => $blueprint]);
    }

    public function preview(Request $request, Page $page): Response
    {
        if (! $this->hasBuilderSchema()) {
            return response('Please run Database Updates in Admin -> System first.', 409);
        }

        Csp::adoptNonce($request->header('X-Cms-Csp-Nonce'));

        $rawSections = $request->input('sections', []);
        if (! is_array($rawSections)) {
            $rawSections = [];
        }

        $baseline = $page->hasSections() ? $page->sections() : $this->defaultSectionsFor($page);
        $sections = BuilderPolicy::prepareSections($request->user(), $rawSections, $baseline);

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
                'message' => __('cms.builder.db_update_required'),
            ], 409);
        }

        if ($page->trashed_at) {
            Trash::refuseSave($request, $page);
        }

        $reserved = Page::reservedSlugs($page->slug);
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
            'blueprint' => ['nullable', 'string', 'max:40'],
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
        if ($tooMany = SectionCatalog::overLimit($validated['sections'])) {
            return response()->json(['ok' => false, 'message' => $tooMany], 422);
        }
        $baseline = $page->hasSections() ? $page->sections() : $this->defaultSectionsFor($page);
        $sanitizedSections = BuilderPolicy::prepareSections($request->user(), $validated['sections'], $baseline);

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
            $updateData['show_in_nav'] = (bool) ($validated['show_in_nav'] ?? $page->show_in_nav);
            $updateData['nav_order'] = (int) ($validated['nav_order'] ?? $page->nav_order);
        }

        $saved = $page->saveUnlessChanged($request, function (Page $current) use ($request, $updateData, $validated): void {
            // Keep the version that is about to be replaced.
            Revision::record(
                Revision::TYPE_PAGE,
                (string) $current->id,
                __('cms.revisions.label_builder', ['title' => $current->title]),
                $current->revisionPayload(),
                $request->user()?->id,
                (int) config('cms.max_revisions', 20)
            );
            if (! empty($validated['slug'])) {
                $updateData['slug'] = Page::generateUniqueSlug($validated['slug'], $current->id);
            }
            $current->update($updateData);
        });
        if (! $saved) {
            return response()->json([
                'ok' => false,
                'message' => __('cms.builder.edit_clash'),
                'edit_version' => $page->editVersion(),
            ], 409);
        }
        BuilderPolicy::enableModulesFor($request->user(), $sanitizedSections);
        // Sample items are public at once, so they wait until the page itself is.
        $isLive = $validated['status'] === Page::STATUS_PUBLISHED;
        if ($isLive) {
            BuilderPolicy::seedSampleDataFor($request->user(), (string) ($validated['blueprint'] ?? ''), $sanitizedSections);
        }

        return response()->json([
            'ok' => true,
            'message' => __($isLive ? 'cms.builder.saved_toast' : 'cms.builder.saved_draft_toast'),
            'public_url' => $page->publicUrl(),
            'edit_version' => $page->editVersion(),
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
            return response()->json(['ok' => false, 'message' => __('cms.builder.db_update_required_short')], 409);
        }

        if ($this->isStructureLockedFor($request)) {
            return response()->json(['ok' => false, 'message' => __('cms.builder.structure_locked_msg')], 403);
        }

        $validated = $request->validate([
            'blueprint' => ['required', 'string', 'max:40'],
        ]);

        $blueprint = (string) $validated['blueprint'];
        $sections = SectionCatalog::blueprint($blueprint);

        $recommendHideChrome = $blueprint === SiteMode::MODE_LINK_IN_BIO;

        return response()->json([
            'ok' => true,
            'message' => BuilderPolicy::addsSampleData($request->user(), $blueprint)
                ? __('cms.builder.blueprint_loaded_samples')
                : __('cms.builder.blueprint_loaded'),
            'sections' => $sections,
            'hide_header' => $recommendHideChrome,
            'hide_footer' => $recommendHideChrome,
        ]);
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
            ->withErrors(['migrate' => __('cms.builder.db_update_before_open')]);
    }

    /**
     * Section catalog with its labels and descriptions in the admin's language.
     *
     * @return array<string, array<string, mixed>>
     */
    private function translatedCatalog(): array
    {
        $catalog = SectionCatalog::definitions();
        foreach ($catalog as $type => $def) {
            $labelKey = 'cms.builder.sec_'.$type.'_label';
            $descKey = 'cms.builder.sec_'.$type.'_desc';
            $catalog[$type]['label'] = Lang::has($labelKey) ? __($labelKey) : ($def['label'] ?? $type);
            $catalog[$type]['desc'] = Lang::has($descKey) ? __($descKey) : ($def['desc'] ?? '');
        }

        return $catalog;
    }

    private function findOrCreateHomePage(?int $userId): Page
    {
        if ($existing = Page::home()) {
            return $existing;
        }

        $sections = SectionCatalog::blueprint(SiteMode::current());

        // Starts as a draft: opening the builder must not swap the theme's home page for the starter
        // layout on the live site. Visitors keep the theme home until the page is set to live and saved.
        return Page::homeOrCreate([
            'title' => 'Home',
            'slug' => 'home-'.Str::lower(Str::random(5)),
            'body' => '',
            'sections_json' => json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status' => Page::STATUS_DRAFT,
            'show_in_nav' => false,
            'nav_order' => 0,
            'author_id' => $userId,
        ]);
    }

    private function isStructureLockedFor(Request $request): bool
    {
        return BuilderPolicy::isStructureLockedFor($request->user());
    }
}
