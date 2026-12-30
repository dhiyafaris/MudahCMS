<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Support\MediaUploader;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MediaController extends Controller
{
    private const PER_PAGE = 24;

    public function index(): View
    {
        $media = Media::query()
            ->with('uploader:id,name')
            ->latest('id')
            ->paginate(self::PER_PAGE);

        return view('admin.media.index', [
            'media' => $media,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $mimes = implode(',', config('cms.allowed_image_mimes', ['jpg', 'jpeg', 'png', 'webp', 'gif']));
        $maxKb = (int) config('cms.max_upload_kb', 5120);

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'image', "mimes:{$mimes}", "max:{$maxKb}"],
        ]);

        $count = 0;
        foreach ($request->file('files', []) as $file) {
            MediaUploader::uploadImage($file, $request->user()?->id);
            $count++;
        }

        return redirect()
            ->route('admin.media.index')
            ->with('success', __('cms.media.uploaded', ['count' => $count]));
    }

    public function update(Request $request, Media $medium): RedirectResponse
    {
        $validated = $request->validate([
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);

        $medium->update($validated);

        return back()->with('success', __('cms.media.alt_updated'));
    }

    public function destroy(Request $request, Media $medium): RedirectResponse
    {
        return $this->deleteOrAsk($request, new Collection([$medium]));
    }

    /** The photos ticked in the library. */
    public function destroySelected(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::PER_PAGE],
            'ids.*' => ['required', 'integer'],
        ])['ids'];

        return $this->deleteOrAsk($request, Media::query()->whereKey($ids)->latest('id')->get());
    }

    /** @param Collection<int, Media> $photos fewer than asked for when someone else just deleted some */
    private function deleteOrAsk(Request $request, Collection $photos): RedirectResponse
    {
        // Deleting an image still shown somewhere leaves a broken picture there: say where first.
        if (! $request->boolean('confirm_in_use')) {
            $inUse = $photos->map(fn (Media $photo) => ['id' => $photo->id, 'name' => $photo->original_name, 'places' => $photo->usedIn()])
                ->filter(fn (array $photo) => $photo['places'] !== [])->values();
            if ($inUse->isNotEmpty()) {
                return $this->backToLibrary($request)->with('media_in_use', [
                    'photos' => $inUse->all(),
                    'all' => $photos->modelKeys(),
                    'others' => array_values(array_diff($photos->modelKeys(), $inUse->pluck('id')->all())),
                ]);
            }
        }

        $photos->each(fn (Media $photo) => MediaUploader::deleteMedia($photo));

        return $this->backToLibrary($request)->with('success', trans_choice('cms.media.deleted', $photos->count()));
    }

    /** The same page of the library, or the last one when that page is empty now. */
    private function backToLibrary(Request $request): RedirectResponse
    {
        $last = max(1, (int) ceil(Media::query()->count() / self::PER_PAGE));
        $page = min(max(1, $request->integer('page')), $last);

        return redirect()->route('admin.media.index', $page > 1 ? ['page' => $page] : []);
    }

    public function listJson(Request $request): JsonResponse
    {
        // The picker shows 60 at a time, newest first; "Load more" asks for the next page and the
        // search box filters by file name or alt text.
        $search = cms_query('q');
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 60;

        $query = Media::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw("original_name LIKE ? ESCAPE '!'", [Media::likePattern($search)])
                ->orWhereRaw("alt_text LIKE ? ESCAPE '!'", [Media::likePattern($search)])))
            ->latest('id');
        $total = (clone $query)->count();

        $items = $query
            ->skip(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn (Media $m) => [
                'id' => $m->id,
                'url' => $m->relativeUrl(),
                'full_url' => $m->url(),
                'original_name' => $m->original_name,
                'alt_text' => $m->alt_text,
                'size' => $m->humanSize(),
                'dimensions' => ($m->width && $m->height) ? "{$m->width}×{$m->height}" : null,
            ]);

        return response()->json(['items' => $items, 'has_more' => $total > $page * $perPage, 'page' => $page]);
    }

    public function uploadJson(Request $request): JsonResponse
    {
        $mimes = implode(',', config('cms.allowed_image_mimes', ['jpg', 'jpeg', 'png', 'webp', 'gif']));
        $maxKb = (int) config('cms.max_upload_kb', 5120);

        $request->validate([
            'image' => ['required', 'file', 'image', "mimes:{$mimes}", "max:{$maxKb}"],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);

        $media = MediaUploader::uploadImage(
            $request->file('image'),
            $request->user()?->id,
            $request->input('alt_text')
        );

        return response()->json([
            'ok' => true,
            'media' => [
                'id' => $media->id,
                'url' => $media->relativeUrl(),
                'full_url' => $media->url(),
                'original_name' => $media->original_name,
                'alt_text' => $media->alt_text,
                'size' => $media->humanSize(),
                'dimensions' => ($media->width && $media->height) ? "{$media->width}×{$media->height}" : null,
            ],
        ]);
    }
}
