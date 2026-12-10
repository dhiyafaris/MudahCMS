<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Models\Media;
use App\Models\Revision;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\MediaUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InlineEditorController extends Controller
{
    /**
     * Save one or multiple inline-edited content blocks via Fetch API.
     */
    public function updateBlocks(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'blocks' => ['required', 'array', 'min:1', 'max:50'],
            'blocks.*.key' => ['required', 'string', 'max:150', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'blocks.*.type' => ['required', Rule::in([
                ContentBlock::TYPE_TEXT,
                ContentBlock::TYPE_RICHTEXT,
                ContentBlock::TYPE_IMAGE,
            ])],
            'blocks.*.content' => ['nullable', 'string', 'max:65000'],
            'blocks.*.label' => ['nullable', 'string', 'max:150'],
            'blocks.*.page_group' => ['nullable', 'string', 'max:80'],
        ]);

        $userId = $request->user()?->id;
        $saved = [];

        DB::transaction(function () use ($validated, $userId, &$saved) {
            foreach ($validated['blocks'] as $item) {
                $type = $item['type'];
                $rawContent = $item['content'] ?? '';

                $cleanContent = match ($type) {
                    ContentBlock::TYPE_RICHTEXT => HtmlSanitizer::sanitize($rawContent),
                    ContentBlock::TYPE_IMAGE => HtmlSanitizer::sanitizeImageUrl($rawContent),
                    default => HtmlSanitizer::sanitizePlainText($rawContent),
                };

                $existing = ContentBlock::where('key', $item['key'])->first();
                if ($existing && $existing->content !== $cleanContent) {
                    Revision::record(
                        Revision::TYPE_BLOCK,
                        $existing->key,
                        'Inline Block: '.($existing->label ?: $existing->key),
                        [
                            'key' => $existing->key,
                            'type' => $existing->type,
                            'page_group' => $existing->page_group,
                            'label' => $existing->label,
                            'content' => $existing->content,
                        ],
                        $userId,
                        (int) config('cms.max_revisions', 20)
                    );
                }

                $block = ContentBlock::updateOrCreate(
                    ['key' => $item['key']],
                    [
                        'type' => $type,
                        'page_group' => ($item['page_group'] ?? '') ?: explode('.', $item['key'])[0],
                        'label' => ($item['label'] ?? '') ?: $item['key'],
                        'content' => $cleanContent,
                        'updated_by' => $userId,
                    ]
                );

                $saved[$block->key] = $block->content;
            }
        });

        Cms::flushMemoryCache();

        return response()->json([
            'ok' => true,
            'message' => __('cms.inline.saved_toast'),
            'saved' => $saved,
        ]);
    }

    /**
     * Upload a new image directly from Visual Inline Editor (Image Swap).
     */
    public function uploadImage(Request $request): JsonResponse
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
            ],
        ]);
    }

    /**
     * List recent Media Library items for Visual Inline Image Swap modal.
     */
    public function mediaList(): JsonResponse
    {
        $items = Media::query()
            ->latest('id')
            ->limit(60)
            ->get()
            ->map(fn (Media $m) => [
                'id' => $m->id,
                'url' => $m->relativeUrl(),
                'full_url' => $m->url(),
                'original_name' => $m->original_name,
                'alt_text' => $m->alt_text,
                'size' => $m->humanSize(),
            ]);

        return response()->json(['items' => $items]);
    }
}
