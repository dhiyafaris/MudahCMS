<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Revision;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\PageBuilder\BuilderPolicy;
use App\Support\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageController extends Controller
{
    public function index(Request $request): View
    {
        $search = cms_query('q');
        $status = cms_query('status');

        $pages = Page::query()
            ->with('author:id,name')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->when(in_array($status, [Page::STATUS_DRAFT, Page::STATUS_PUBLISHED], true), fn ($q) => $q->where('status', $status))
            ->orderBy('nav_order')
            ->latest('updated_at')
            ->paginate(12)
            ->withQueryString();

        return view('admin.pages.index', [
            'pages' => $pages,
            'search' => $search,
            'status' => $status,
            'menuShowsBlog' => Cms::setting('menu_show_blog', '1') !== '0',
            'menuShowsWhatsapp' => Cms::setting('menu_show_whatsapp', '1') !== '0',
            'blogModuleEnabled' => Cms::moduleEnabled('blog'),
            'blogLabel' => Cms::blogLabel(),
            'hasWhatsapp' => Cms::whatsappUrl() !== null,
        ]);
    }

    /**
     * With the Client Structure Lock on, a client edits each page's words and pictures but not the
     * site's shape: no new or deleted pages, addresses or menu changes (the builder works the same).
     */
    private function abortIfStructureLocked(Request $request): void
    {
        abort_if(BuilderPolicy::isStructureLockedFor($request->user()), 403, __('cms.pages.structure_locked'));
    }

    public function toggleNav(Request $request, Page $page): RedirectResponse
    {
        $this->abortIfStructureLocked($request);
        if ($page->is_home) {
            return back()->with('success', __('cms.pages.home_always_in_menu'));
        }

        $page->update([
            'show_in_nav' => ! $page->show_in_nav,
        ]);

        return back()->with('success', __('cms.pages.menu_toggled'));
    }

    public function updateMenuSettings(Request $request): RedirectResponse
    {
        $this->abortIfStructureLocked($request);
        Cms::setSetting('menu_show_blog', $request->boolean('menu_show_blog') ? '1' : '0', 'general');
        Cms::setSetting('menu_show_whatsapp', $request->boolean('menu_show_whatsapp') ? '1' : '0', 'general');
        Cms::flushMemoryCache();

        return back()->with('success', __('cms.pages.menu_settings_saved'));
    }

    public function create(Request $request): View
    {
        $this->abortIfStructureLocked($request);

        return view('admin.pages.form', [
            'page' => new Page([
                'status' => Page::STATUS_PUBLISHED,
                'show_in_nav' => true,
                'nav_order' => (int) Page::max('nav_order') + 1,
            ]),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->abortIfStructureLocked($request);
        $data = $this->validatePage($request);

        $data['body'] = HtmlSanitizer::sanitize($data['body'] ?? '');
        $data['featured_image'] = HtmlSanitizer::sanitizeImageUrl($data['featured_image'] ?? '') ?: null;
        $data['show_in_nav'] = $request->boolean('show_in_nav');
        $data['nav_order'] = (int) ($data['nav_order'] ?? 0);
        $data['author_id'] = $request->user()->id;

        // The address is chosen and used in one go, so two pages saved at once can't get the same one.
        $page = DB::transaction(fn (): Page => Page::create(['slug' => Page::generateUniqueSlug($data['slug'] ?: $data['title'])] + $data), 3);

        return redirect()
            ->route('admin.pages.edit', $page)
            ->with('success', __('cms.pages.created'));
    }

    public function edit(Page $page): View
    {
        return view('admin.pages.form', [
            'page' => $page,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        if ($page->trashed_at) {
            Trash::refuseSave($request, $page);
        }
        $locked = BuilderPolicy::isStructureLockedFor($request->user());
        if ($locked) {
            $request->merge(['slug' => $page->slug]);
        }
        $data = $this->validatePage($request, $page);
        $data['body'] = HtmlSanitizer::sanitize($data['body'] ?? '');
        $data['featured_image'] = HtmlSanitizer::sanitizeImageUrl($data['featured_image'] ?? '') ?: null;
        $data['show_in_nav'] = $request->boolean('show_in_nav');
        $data['nav_order'] = (int) ($data['nav_order'] ?? 0);
        if ($page->hasSections()) {
            // The Page Builder's sections are what visitors see, so the form has no body field to save.
            unset($data['body']);
        }
        if ($locked) {
            // The address and menu place are part of the site's structure: they stay as they are.
            unset($data['slug']);
            $data['show_in_nav'] = $page->show_in_nav;
            $data['nav_order'] = $page->nav_order;
        }

        $saved = $page->saveUnlessChanged($request, function (Page $current) use ($request, $data): void {
            Revision::record(
                Revision::TYPE_PAGE,
                (string) $current->id,
                __('cms.revisions.label_page', ['title' => $current->title]),
                $current->revisionPayload(),
                $request->user()?->id,
                (int) config('cms.max_revisions', 20)
            );
            if (isset($data['slug'])) {
                $data['slug'] = Page::generateUniqueSlug($data['slug'] ?: $data['title'], $current->id);
            }
            $current->update($data);
        });
        if (! $saved) {
            // The form comes back with what was typed and the new version, so saving again goes through.
            return back()->withInput()->withErrors(['edit_version' => __('cms.common.edit_clash')]);
        }

        return redirect()
            ->route('admin.pages.edit', $page)
            ->with('success', __('cms.pages.updated'));
    }

    public function destroy(Request $request, Page $page): RedirectResponse
    {
        $this->abortIfStructureLocked($request);
        if (! Page::trashReady()) {
            return back()->withErrors(['trash' => __('cms.trash.needs_update')]);
        }
        if (! $page->moveToTrash() && $page->isTheHome()) {
            return redirect()
                ->route('admin.pages.index')
                ->withErrors(['page' => __('cms.pages.home_cannot_delete')]);
        }

        return redirect()
            ->route('admin.pages.index')
            ->with('success', __('cms.trash.moved', ['days' => Page::TRASH_DAYS]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePage(Request $request, ?Page $page = null): array
    {
        $rawSlug = Str::slug((string) $request->input('slug', ''));
        $request->merge(['slug' => $rawSlug]);

        $reserved = Page::reservedSlugs($page?->slug);

        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::notIn($reserved),
                Rule::unique('pages', 'slug')->ignore($page?->id),
            ],
            'body' => ['nullable', 'string'],
            'featured_image' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in([Page::STATUS_DRAFT, Page::STATUS_PUBLISHED])],
            'show_in_nav' => ['nullable', 'boolean'],
            'nav_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
        ], [
            'slug.not_in' => __('cms.pages.slug_reserved'),
        ]);
    }
}
