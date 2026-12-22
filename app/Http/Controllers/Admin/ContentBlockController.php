<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentBlock;
use App\Models\Revision;
use App\Support\Cms;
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
        $clean = ContentBlock::sanitizeContent((string) $block->type, $raw);

        $this->keepVersion($block, $request->user()?->id);
        $block->update([
            'content' => $clean,
            'updated_by' => $request->user()?->id,
        ]);

        Cms::flushMemoryCache();

        return back()->with('success', __('cms.blocks.updated'));
    }

    public function destroy(Request $request, ContentBlock $block): RedirectResponse
    {
        $this->keepVersion($block, $request->user()?->id);
        $block->delete();
        Cms::flushMemoryCache();

        return back()->with('success', __('cms.blocks.reset_done'));
    }

    /** So Version History can bring the text back. */
    private function keepVersion(ContentBlock $block, ?int $userId): void
    {
        Revision::record(
            Revision::TYPE_BLOCK,
            $block->key,
            $block->label ?: $block->key,
            $block->only(['key', 'type', 'page_group', 'label', 'content']),
            $userId,
            (int) config('cms.max_revisions', 20)
        );
    }
}
