<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Revision;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionReplacer;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\HtmlSanitizer;
use App\Support\PageBuilder\BuilderPolicy;
use App\Support\ThemeManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class RevisionController extends Controller
{
    public function index(Request $request): View
    {
        $type = cms_query('type');
        $isSuperAdmin = $request->user()->isSuperAdmin();

        $query = Revision::query()
            ->with('user:id,name')
            ->latest('id');

        if (! $isSuperAdmin) {
            $query->whereNotIn('resource_type', Revision::CODE_TYPES);
        }

        if ($type !== '') {
            $query->where('resource_type', $type);
        }

        return view('admin.revisions.index', [
            'revisions' => $query->paginate(20)->withQueryString(),
            'selectedType' => $type,
            'hasBlockRevisions' => Revision::query()->where('resource_type', Revision::TYPE_BLOCK)->exists(),
        ]);
    }

    /** @param  class-string<Page|Post>  $model */
    private function whyMissing(string $model, Revision $revision): string
    {
        $inTrash = $model::trashReady() && $model::inTrash()->whereKey((int) $revision->resource_key)->exists();

        return __($inTrash ? 'cms.revisions.target_in_trash' : 'cms.revisions.target_missing');
    }

    public function restore(Request $request, Revision $revision): RedirectResponse
    {
        $user = $request->user();
        $payload = is_array($revision->payload) ? $revision->payload : [];

        if (in_array($revision->resource_type, Revision::CODE_TYPES, true) && ! $user->isSuperAdmin()) {
            abort(403, __('cms.auth.forbidden'));
        }

        // An empty field was saved as null and comes back empty. A field the saved version does not
        // have at all (kept by an older release) stays as it is now.
        $was = fn (string $field, Model $now): mixed => array_key_exists($field, $payload) ? $payload[$field] : $now->{$field};

        // Each case saves what is there now just before overwriting it (once its checks pass),
        // so a restore can itself be undone.
        switch ($revision->resource_type) {
            case Revision::TYPE_BLOCK:
                $this->keepCurrentVersion($revision, $user->id);
                $blockType = (string) ($payload['type'] ?? ContentBlock::TYPE_TEXT);
                ContentBlock::updateOrCreate(
                    ['key' => $payload['key'] ?? $revision->resource_key],
                    [
                        'type' => $blockType,
                        'page_group' => $payload['page_group'] ?? 'general',
                        'label' => $payload['label'] ?? $revision->resource_key,
                        // Restored content goes through the same cleaning as a normal save.
                        'content' => ContentBlock::sanitizeContent($blockType, (string) ($payload['content'] ?? '')),
                        'updated_by' => $user->id,
                    ]
                );
                Cms::flushMemoryCache();
                break;

            case Revision::TYPE_POST:
                $post = Post::find((int) $revision->resource_key);
                if (! $post) {
                    return back()->withErrors(['revision' => $this->whyMissing(Post::class, $revision)]);
                }
                $this->keepCurrentVersion($revision, $user->id);
                $post->update([
                    'title' => $payload['title'] ?? $post->title,
                    'excerpt' => $was('excerpt', $post),
                    'category' => $was('category', $post),
                    'published_at' => $was('published_at', $post),
                    'body' => HtmlSanitizer::sanitize((string) $was('body', $post)),
                    'featured_image' => HtmlSanitizer::sanitizeImageUrl((string) $was('featured_image', $post)) ?: null,
                    'status' => $payload['status'] ?? $post->status,
                    'meta_title' => $was('meta_title', $post),
                    'meta_description' => $was('meta_description', $post),
                ]);
                break;

            case Revision::TYPE_PAGE:
                $page = Page::find((int) $revision->resource_key);
                if (! $page) {
                    return back()->withErrors(['revision' => $this->whyMissing(Page::class, $revision)]);
                }
                $this->keepCurrentVersion($revision, $user->id);
                $locked = BuilderPolicy::isStructureLockedFor($user);
                $updates = [
                    'title' => $payload['title'] ?? $page->title,
                    'body' => HtmlSanitizer::sanitize((string) $was('body', $page)),
                    'featured_image' => HtmlSanitizer::sanitizeImageUrl((string) $was('featured_image', $page)) ?: null,
                    'status' => $payload['status'] ?? $page->status,
                    'meta_title' => $was('meta_title', $page),
                    'meta_description' => $was('meta_description', $page),
                ];

                // Sections follow the same rules as a builder save: cleaned, and under the
                // Client Structure Lock only their content can change, never the layout.
                $restored = is_string($payload['sections_json'] ?? null) ? json_decode($payload['sections_json'], true) : null;
                if (is_array($restored) && (! $locked || $page->hasSections())) {
                    $sections = BuilderPolicy::prepareSections($user, $restored, $page->hasSections() ? $page->sections() : []);
                    $updates['sections_json'] = json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    BuilderPolicy::enableModulesFor($user, $sections);
                } elseif (! $locked && array_key_exists('sections_json', $payload) && $payload['sections_json'] === null) {
                    // An ordinary page at the time: its text only shows again without sections.
                    $updates['sections_json'] = null;
                }

                // Menu placement is part of the site structure.
                if (! $locked) {
                    $updates['show_in_nav'] = $payload['show_in_nav'] ?? $page->show_in_nav;
                    $updates['nav_order'] = $payload['nav_order'] ?? $page->nav_order;
                    foreach (['hide_header', 'hide_footer'] as $column) {
                        if (isset($payload[$column]) && array_key_exists($column, $page->getAttributes())) {
                            $updates[$column] = (bool) $payload[$column];
                        }
                    }
                }

                $page->update($updates);
                break;

            case Revision::TYPE_THEME_TOKENS:
                $this->keepCurrentVersion($revision, $user->id);
                ThemeManager::restoreDesignSnapshot($payload, $revision->resource_key);
                break;

            case Revision::TYPE_THEME_FILE:
                $slug = (string) ($payload['slug'] ?? '');
                $file = (string) ($payload['file'] ?? '');
                $content = (string) ($payload['content'] ?? '');
                if (! ExtensionSlug::isValid($slug) || ! ExtensionSlug::isSafeRelativePath($file)) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                if (ThemeManager::isBuiltIn($slug)) {
                    return back()->withErrors(['revision' => __('cms.studio.built_in_read_only')]);
                }
                $errors = ExtensionSecurityScanner::validateSingleFile('theme', $file, $content);
                if ($errors !== []) {
                    return back()->withErrors(['revision' => $errors]);
                }
                $targetPath = ThemeManager::themesPath().'/'.$slug.'/'.$file;
                if (! File::isDirectory(dirname($targetPath))) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                $lock = ExtensionReplacer::lock('theme', $slug);
                $this->keepCurrentVersion($revision, $user->id);
                ExtensionReplacer::putFile($targetPath, $content);
                if (str_starts_with($file, 'assets/')) {
                    ThemeManager::syncAssetsToPublic($slug);
                }
                break;

            case Revision::TYPE_ADDON_FILE:
                $slug = (string) ($payload['slug'] ?? '');
                $file = (string) ($payload['file'] ?? '');
                $content = (string) ($payload['content'] ?? '');
                $targetDir = ExtensionSlug::directory(AddonManager::addonsPath(), $slug);
                if ($targetDir === null || ! File::isDirectory($targetDir) || ! in_array($file, ['addon.json', 'template.html', 'style.css'], true)) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                $errors = ExtensionSecurityScanner::validateSingleFile('addon', $file, $content);
                if ($errors !== []) {
                    return back()->withErrors(['revision' => $errors]);
                }
                $lock = ExtensionReplacer::lock('addon', $slug);
                $this->keepCurrentVersion($revision, $user->id);
                ExtensionReplacer::putFile($targetDir.'/'.$file, $content);
                AddonManager::flushCache();
                break;
        }

        return back()->with('success', __('cms.revisions.restored', ['label' => $revision->label]));
    }

    /** Records the item's current state as a version of its own, labelled as taken before a restore. */
    private function keepCurrentVersion(Revision $revision, int $userId): void
    {
        $key = $revision->resource_key;
        $payload = null;
        switch ($revision->resource_type) {
            case Revision::TYPE_BLOCK:
                $block = ContentBlock::query()->where('key', $key)->first();
                $payload = $block ? $block->only(['key', 'type', 'page_group', 'label', 'content']) : null;
                break;
            case Revision::TYPE_POST:
                $payload = Post::find((int) $key)?->revisionPayload();
                break;
            case Revision::TYPE_PAGE:
                $payload = Page::find((int) $key)?->revisionPayload();
                break;
            case Revision::TYPE_THEME_TOKENS:
                $payload = ThemeManager::designSnapshot((string) ($revision->payload['slug'] ?? $key));
                break;
            case Revision::TYPE_THEME_FILE:
            case Revision::TYPE_ADDON_FILE:
                $slug = (string) ($revision->payload['slug'] ?? '');
                $file = (string) ($revision->payload['file'] ?? '');
                $base = $revision->resource_type === Revision::TYPE_THEME_FILE ? ThemeManager::themesPath() : AddonManager::addonsPath();
                $path = $base.'/'.$slug.'/'.$file;
                if (ExtensionSlug::isValid($slug) && ExtensionSlug::isSafeRelativePath($file) && is_file($path)) {
                    $payload = ['slug' => $slug, 'file' => $file, 'content' => (string) File::get($path)];
                }
                break;
        }
        if ($payload === null) {
            return;
        }

        Revision::record(
            $revision->resource_type,
            $key,
            __('cms.revisions.before_restore', ['label' => $revision->label]),
            $payload,
            $userId,
            (int) config('cms.max_revisions', 20)
        );
    }
}
