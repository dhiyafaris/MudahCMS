<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Support\Cms;
use App\Support\PrivacyAnalytics;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $analytics = PrivacyAnalytics::summary();

        return view('admin.dashboard', [
            'stats' => [
                'posts_published' => Post::where('status', Post::STATUS_PUBLISHED)->count(),
                'posts_draft' => Post::where('status', Post::STATUS_DRAFT)->count(),
                'pages_total' => Page::count(),
                'media_total' => Media::count(),
                'unread_messages' => FormSubmission::where('is_read', false)->count(),
                'views_30d' => $analytics['last_30'],
            ],
            'recentPosts' => Post::query()
                ->with('author:id,name')
                ->latest('updated_at')
                ->limit(5)
                ->get(),
            'activeTheme' => Cms::activeTheme(),
        ]);
    }
}
