<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\SecurityLog;
use App\Support\Cms;
use App\Support\Export\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionController extends Controller
{
    public function index(Request $request): View
    {
        FormSubmission::pruneExpired();

        $addonFilter = (string) $request->query('addon', '');

        $submissions = FormSubmission::query()
            ->when($addonFilter !== '', fn ($q) => $q->where('addon_slug', $addonFilter))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $unreadCount = FormSubmission::where('is_read', false)->count();
        $addonSlugs = FormSubmission::query()->distinct()->pluck('addon_slug')->all();

        return view('admin.submissions.index', [
            'submissions' => $submissions,
            'unreadCount' => $unreadCount,
            'addonSlugs' => $addonSlugs,
            'addonFilter' => $addonFilter,
        ]);
    }

    /** One row per message; each form field becomes a column, in order of first appearance. */
    public function export(Request $request): StreamedResponse
    {
        $addonFilter = (string) $request->query('addon', '');
        $query = FormSubmission::query()->when($addonFilter !== '', fn ($q) => $q->where('addon_slug', $addonFilter));

        $fields = [];
        (clone $query)->select(['id', 'data'])->lazyById(200)->each(function (FormSubmission $s) use (&$fields) {
            foreach (array_keys((array) $s->data) as $key) {
                $fields[(string) $key] = true;
            }
        });
        $fields = array_keys($fields);

        $user = $request->user();
        SecurityLog::record('form_messages_exported', 'info', $user, $user?->email, 'Exported form messages as CSV'.($addonFilter !== '' ? " (form: {$addonFilter})" : '').'.');

        return CsvExport::download(
            'form-messages-'.Cms::localNow()->format('Y-m-d').'.csv',
            array_merge(['Date', 'Form', 'Page'], $fields),
            $query,
            fn (FormSubmission $s) => array_merge(
                [Cms::localTime($s->created_at)?->format('Y-m-d H:i'), $s->form_title ?: $s->addon_slug, $s->page_url],
                array_map(fn ($f) => is_scalar($v = ((array) $s->data)[$f] ?? '') ? $v : json_encode($v), $fields),
            ),
        );
    }

    public function toggleRead(FormSubmission $submission): RedirectResponse
    {
        $submission->update(['is_read' => ! $submission->is_read]);

        return back()->with('success', __('cms.forms.status_updated'));
    }

    public function destroy(FormSubmission $submission): RedirectResponse
    {
        $submission->delete();

        return back()->with('success', __('cms.forms.deleted'));
    }
}
