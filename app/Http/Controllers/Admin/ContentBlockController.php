<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContentBlockController extends Controller
{
    public function index(): View
    {
        $blocks = ContentBlock::query()
            ->with('editor:id,name')
            ->orderBy('page_group')
            ->orderBy('key')
            ->get();

        return view('admin.blocks.index', [
            'blocks' => $blocks,
        ]);
    }

    public function update(Request $request, ContentBlock $block): RedirectResponse
    {
        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:65000'],
        ]);

        $raw = $validated['content'] ?? '';
        $clean = match ($block->type) {
            ContentBlock::TYPE_RICHTEXT => HtmlSanitizer::sanitize($raw),
            ContentBlock::TYPE_IMAGE => HtmlSanitizer::sanitizeImageUrl($raw),
            default => HtmlSanitizer::sanitizePlainText($raw),
        };

        $block->update([
            'content' => $clean,
            'updated_by' => $request->user()?->id,
        ]);

        Cms::flushMemoryCache();

        return back()->with('success', __('cms.blocks.updated'));
    }

    public function destroy(ContentBlock $block): RedirectResponse
    {
        $block->delete();
        Cms::flushMemoryCache();

        return back()->with('success', __('cms.blocks.reset_done'));
    }
}
