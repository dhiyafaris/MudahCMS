<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageView;
use App\Support\Cms;
use App\Support\PrivacyAnalytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(): View
    {
        return view('admin.analytics.index', [
            'stats' => PrivacyAnalytics::summary(),
        ]);
    }

    public function toggle(): RedirectResponse
    {
        $next = PrivacyAnalytics::isEnabled() ? '0' : '1';
        Cms::setSetting('analytics_enabled', $next, 'technical');

        return redirect()
            ->route('admin.analytics.index')
            ->with('success', __('cms.analytics.toggled'));
    }

    public function reset(): RedirectResponse
    {
        PageView::truncate();

        return redirect()
            ->route('admin.analytics.index')
            ->with('success', __('cms.analytics.reset_done'));
    }
}
