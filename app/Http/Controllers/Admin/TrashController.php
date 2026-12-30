<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Support\Cms;
use App\Support\PageBuilder\BuilderPolicy;
use App\Support\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One Trash each for pages, articles and products. The route says which. */
class TrashController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        [$type, $model] = $this->which($request);
        if (! $model::trashReady()) {
            return redirect()->route("admin.{$type}.index")->withErrors(['trash' => __('cms.trash.needs_update')]);
        }

        return view('admin.trash.index', [
            'type' => $type,
            'items' => $model::inTrash()->latest('trashed_at')->orderByDesc('id')->paginate(15),
            'days' => $model::TRASH_DAYS,
            'listName' => $type === 'posts' ? Cms::blogLabel() : __("cms.{$type}.title"),
        ]);
    }

    public function putBack(Request $request): RedirectResponse
    {
        [$type, $model] = $this->which($request);
        $item = $model::trashReady() ? $model::putBack((int) $request->route('id')) : null;
        if (! $item) {
            return $this->toTrash($type)->withErrors(['trash' => __('cms.trash.gone')]);
        }

        return $this->toTrash($type)->with('success', __('cms.trash.put_back_'.$type, [
            'name' => $item->title ?? $item->name,
            'address' => $item->slug,
        ]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        [$type, $model] = $this->which($request);
        $deleted = $model::trashReady() ? $model::deleteForever($model::inTrash()->whereKey((int) $request->route('id'))) : 0;

        return $deleted > 0
            ? $this->toTrash($type)->with('success', __('cms.trash.deleted'))
            : $this->toTrash($type)->withErrors(['trash' => __('cms.trash.gone')]);
    }

    private function toTrash(string $type): RedirectResponse
    {
        return redirect()->route("admin.{$type}.trash");
    }

    /** @return array{string, class-string<Page|Post|Product>} */
    private function which(Request $request): array
    {
        $type = (string) $request->route('type');
        $model = Trash::TYPES[$type];
        // With the Client Structure Lock on, a client can't add or remove pages, from here either.
        abort_if($model === Page::class && BuilderPolicy::isStructureLockedFor($request->user()), 403, __('cms.pages.structure_locked'));

        return [$type, $model];
    }
}
