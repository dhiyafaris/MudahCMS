<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BioLink;
use App\Models\FormSubmission;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\Order;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Support\Backup\BackupManager;
use App\Support\Backup\OffsiteBackup;
use App\Support\Cms;
use App\Support\PrivacyAnalytics;
use App\Support\Update\NewVersionAlert;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        FormSubmission::pruneExpired();
        BackupManager::runDailyIfDue();
        Cms::clearExpiredCache();
        $analytics = PrivacyAnalytics::summary();
        return view('admin.dashboard', [
            'stats' => [
                'posts_published' => Post::where('status', Post::STATUS_PUBLISHED)->count(),
                'posts_draft' => Post::where('status', Post::STATUS_DRAFT)->count(),
                'pages_total' => Page::count(),
                'media_total' => Media::count(),
                'unread_messages' => FormSubmission::where('is_read', false)->count(),
                'views_30d' => $analytics['last_30'],
                'products_total' => Product::count(),
                'orders_pending' => Order::where('order_status', Order::STATUS_NEW)->count(),
                'gallery_total' => GalleryItem::count(),
                'bio_links_total' => BioLink::count(),
            ],
            'recentPosts' => Post::query()
                ->with('author:id,name')
                ->latest('updated_at')
                ->limit(5)
                ->get(),
            'newVersion' => auth()->user()->isSuperAdmin() ? NewVersionAlert::newerVersion() : null,
            'offsiteProblems' => auth()->user()->isSuperAdmin() ? array_filter(array_map(fn ($backup) => $backup->problem(), OffsiteBackup::all())) : [],
            'activeTheme' => Cms::activeTheme(),
            'modules' => Cms::enabledModules(),
        ]);
    }
}
