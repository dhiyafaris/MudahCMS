<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
