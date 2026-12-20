<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Support\MediaUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MediaController extends Controller
{
    public function index(): View
    {
        $media = Media::query()
            ->with('uploader:id,name')
            ->latest('id')
            ->paginate(24);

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
        // Deleting an image still shown somewhere leaves a broken picture there: say where first.
        if (! $request->boolean('confirm_in_use')) {
            $places = $medium->usedIn();
            if ($places !== []) {
                return redirect()
                    ->route('admin.media.index')
                    ->with('media_in_use', ['id' => $medium->id, 'name' => $medium->original_name, 'places' => $places]);
            }
        }

        MediaUploader::deleteMedia($medium);

        return redirect()
            ->route('admin.media.index')
            ->with('success', __('cms.media.deleted'));
    }

    public function listJson(Request $request): JsonResponse
    {
        // The picker shows 60 at a time, newest first; "Load more" asks for the next page and the
        // search box filters by file name or alt text.
        $search = trim((string) $request->query('q', ''));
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
