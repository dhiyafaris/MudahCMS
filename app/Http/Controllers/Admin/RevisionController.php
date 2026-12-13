<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Post;
use App\Models\Revision;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class RevisionController extends Controller
{
    public function index(Request $request): View
    {
        $type = (string) $request->query('type', '');
        $isSuperAdmin = $request->user()->isSuperAdmin();

        $query = Revision::query()
            ->with('user:id,name')
            ->latest('id');

        if (! $isSuperAdmin) {
            $query->where('resource_type', '!=', Revision::TYPE_THEME_FILE);
        }

        if ($type !== '') {
            $query->where('resource_type', $type);
        }

        return view('admin.revisions.index', [
            'revisions' => $query->paginate(20)->withQueryString(),
            'selectedType' => $type,
        ]);
    }

    public function restore(Request $request, Revision $revision): RedirectResponse
    {
        $user = $request->user();
        $payload = is_array($revision->payload) ? $revision->payload : [];

        if ($revision->resource_type === Revision::TYPE_THEME_FILE && ! $user->isSuperAdmin()) {
            abort(403, __('cms.auth.forbidden'));
        }

        switch ($revision->resource_type) {
            case Revision::TYPE_BLOCK:
                ContentBlock::updateOrCreate(
                    ['key' => $payload['key'] ?? $revision->resource_key],
                    [
                        'type' => $payload['type'] ?? ContentBlock::TYPE_TEXT,
                        'page_group' => $payload['page_group'] ?? 'general',
                        'label' => $payload['label'] ?? $revision->resource_key,
                        'content' => $payload['content'] ?? '',
                        'updated_by' => $user->id,
                    ]
                );
                Cms::flushMemoryCache();
                break;

            case Revision::TYPE_POST:
                $post = Post::find((int) $revision->resource_key);
                if (! $post) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                $post->update([
                    'title' => $payload['title'] ?? $post->title,
                    'excerpt' => $payload['excerpt'] ?? $post->excerpt,
                    'body' => $payload['body'] ?? $post->body,
                    'featured_image' => $payload['featured_image'] ?? $post->featured_image,
                    'status' => $payload['status'] ?? $post->status,
                    'meta_title' => $payload['meta_title'] ?? $post->meta_title,
                    'meta_description' => $payload['meta_description'] ?? $post->meta_description,
                ]);
                break;

            case Revision::TYPE_PAGE:
                $page = Page::find((int) $revision->resource_key);
                if (! $page) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                $page->update([
                    'title' => $payload['title'] ?? $page->title,
                    'body' => $payload['body'] ?? $page->body,
                    'sections_json' => array_key_exists('sections_json', $payload) ? $payload['sections_json'] : $page->sections_json,
                    'featured_image' => $payload['featured_image'] ?? $page->featured_image,
                    'status' => $payload['status'] ?? $page->status,
                    'show_in_nav' => $payload['show_in_nav'] ?? $page->show_in_nav,
                    'nav_order' => $payload['nav_order'] ?? $page->nav_order,
                    'meta_title' => $payload['meta_title'] ?? $page->meta_title,
                    'meta_description' => $payload['meta_description'] ?? $page->meta_description,
                ]);
                break;

            case Revision::TYPE_THEME_TOKENS:
                $slug = (string) ($payload['slug'] ?? $revision->resource_key);
                ThemeManager::saveTokens($slug, is_array($payload['tokens'] ?? null) ? $payload['tokens'] : []);
                break;

            case Revision::TYPE_THEME_FILE:
                $slug = (string) ($payload['slug'] ?? '');
                $file = (string) ($payload['file'] ?? '');
                $content = (string) ($payload['content'] ?? '');
                if (! ExtensionSlug::isValid($slug) || ! ExtensionSlug::isSafeRelativePath($file)) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                $errors = ExtensionSecurityScanner::validateSingleFile('theme', $file, $content);
                if ($errors !== []) {
                    return back()->withErrors(['revision' => $errors]);
                }
                $targetPath = ThemeManager::themesPath().'/'.$slug.'/'.$file;
                if (! File::isDirectory(dirname($targetPath))) {
                    return back()->withErrors(['revision' => __('cms.revisions.target_missing')]);
                }
                File::put($targetPath, $content);
                if (str_starts_with($file, 'assets/')) {
                    ThemeManager::syncAssetsToPublic($slug);
                }
                break;
        }

        return back()->with('success', __('cms.revisions.restored', ['label' => $revision->label]));
    }
}
