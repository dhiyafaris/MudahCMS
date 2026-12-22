<?php

namespace App\Support;

use App\Models\PageView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Cookie-Free, IP-Free Privacy-First Page View Analytics (TeenyCMS-inspired).
 * Stores ONLY daily aggregate counts per path — zero personal data, zero cookie banners.
 */
class PrivacyAnalytics
{
    private const BOT_PATTERNS = '/bot|crawl|spider|slurp|mediapartners|lighthouse|headless|curl|wget|python-requests/i';

    public static function isEnabled(): bool
    {
        return (string) Cms::setting('analytics_enabled', '1') !== '0';
    }

    public static function record(Request $request, string $pageTitle = ''): void
    {
        if (! self::isEnabled() || ! $request->isMethod('GET')) {
            return;
        }

        // "Load more" in a shop or gallery fetches the same page again: that is not another visit.
        if ($request->hasHeader('X-Mc-List')) {
            return;
        }

        // Do not skew client visitor stats when logged-in admins are editing
        if (Cms::canInlineEdit()) {
            return;
        }

        $ua = (string) $request->userAgent();
        if ($ua !== '' && preg_match(self::BOT_PATTERNS, $ua)) {
            return;
        }

        $path = '/'.ltrim($request->path(), '/');
        if ($path === '//') {
            $path = '/';
        }

        try {
            if (! Schema::hasTable('page_views')) {
                return;
            }

            $today = Cms::localNow()->format('Y-m-d');

            DB::table('page_views')->upsert(
                [
                    'view_date' => $today,
                    'path' => mb_substr($path, 0, 255),
                    'page_title' => mb_substr($pageTitle, 0, 255),
                    'views' => 1,
                ],
                ['view_date', 'path'],
                [
                    'views' => DB::raw('views + 1'),
                    'page_title' => mb_substr($pageTitle, 0, 255),
                ]
            );
        } catch (Throwable) {
            // Analytics must never interrupt page rendering
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        $today = Cms::localNow()->format('Y-m-d');
        $last7Start = Cms::localNow()->subDays(6)->format('Y-m-d');
        $last14Start = Cms::localNow()->subDays(13)->format('Y-m-d');
        $last30Start = Cms::localNow()->subDays(29)->format('Y-m-d');

        $todayViews = (int) PageView::where('view_date', $today)->sum('views');
        $last7Views = (int) PageView::where('view_date', '>=', $last7Start)->sum('views');
        $last30Views = (int) PageView::where('view_date', '>=', $last30Start)->sum('views');
        $totalViews = (int) PageView::sum('views');

        // Daily series for the last 14 days
        $rawDaily = PageView::query()
            ->select('view_date', DB::raw('SUM(views) as total'))
            ->where('view_date', '>=', $last14Start)
            ->groupBy('view_date')
            ->pluck('total', 'view_date')
            ->all();

        $daily = [];
        $maxDaily = 1;
        for ($i = 13; $i >= 0; $i--) {
            $d = Cms::localNow()->subDays($i)->format('Y-m-d');
            $val = (int) ($rawDaily[$d] ?? 0);
            if ($val > $maxDaily) {
                $maxDaily = $val;
            }
            $daily[] = [
                'date' => $d,
                'label' => Cms::localNow()->subDays($i)->format('d M'),
                'views' => $val,
            ];
        }

        $topPages = PageView::query()
            ->select('path', DB::raw('MAX(page_title) as page_title'), DB::raw('SUM(views) as total_views'))
            ->where('view_date', '>=', $last30Start)
            ->groupBy('path')
            ->orderByDesc('total_views')
            ->limit(15)
            ->get();

        return [
            'today' => $todayViews,
            'last_7' => $last7Views,
            'last_30' => $last30Views,
            'total' => $totalViews,
            'daily' => $daily,
            'max_daily' => $maxDaily,
            'top_pages' => $topPages,
            'enabled' => self::isEnabled(),
        ];
    }
}
