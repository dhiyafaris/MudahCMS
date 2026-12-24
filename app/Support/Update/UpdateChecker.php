<?php

namespace App\Support\Update;

use App\Support\Cms;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Asks GitHub for the newest published release (drafts and pre-releases are never offered)
 * and remembers the answer for 12 hours, so the API is called at most twice a day.
 */
class UpdateChecker
{
    private const CACHE_KEY = 'mudah-update-latest';

    /** The newest version seen, kept after the cache expires so the dashboard never waits for GitHub. */
    public const LATEST_SETTING = 'update_latest_version';

    public static function repository(): string
    {
        return (string) config('cms.update_repository', 'dhiyafaris/MudahCMS');
    }

    public static function currentVersion(): string
    {
        return (string) config('cms.version');
    }

    /**
     * @return array{version: string, notes_url: string, zip_url: string, zip_size: int, sig_url: ?string, checked_at: int}|array{error: string, checked_at: int}|null
     */
    public static function latest(bool $refresh = false): ?array
    {
        if ($refresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        // A good answer is kept 12 hours. A failed check (GitHub busy, no network) only 30 minutes,
        // so one bad moment does not hide a new version for half a day.
        $result = self::fetch();
        Cache::put(self::CACHE_KEY, $result, isset($result['error']) ? now()->addMinutes(30) : now()->addHours(12));
        if (isset($result['version'])) {
            Cms::setSetting(self::LATEST_SETTING, $result['version'], 'technical');
        }

        return $result;
    }

    /** The newer release when there is one, otherwise null (also when the check failed). */
    public static function available(): ?array
    {
        $latest = self::latest();

        return isset($latest['version']) && version_compare($latest['version'], self::currentVersion(), '>')
            ? $latest
            : null;
    }

    private static function fetch(): array
    {
        $repo = self::repository();
        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'MudahCMS-Updater'])
                ->get("https://api.github.com/repos/{$repo}/releases/latest");
            if (! $response->successful()) {
                return ['error' => __('cms.update.err_github_status', ['status' => $response->status()]), 'checked_at' => time()];
            }

            return self::parse((array) $response->json(), $repo) + ['checked_at' => time()];
        } catch (Throwable) {
            return ['error' => __('cms.update.err_github_unreachable'), 'checked_at' => time()];
        }
    }

    /** Only well-formed releases of this repository, with an upgrade ZIP, are accepted. */
    public static function parse(array $release, string $repo): array
    {
        $tag = (string) ($release['tag_name'] ?? '');
        if (! preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $m) || ! empty($release['draft']) || ! empty($release['prerelease'])) {
            return ['error' => __('cms.update.err_release_version')];
        }
        $version = $m[1];
        $zipName = "mudah-cms-{$version}-upgrade.zip";
        $prefix = "https://github.com/{$repo}/releases/download/";

        $zip = $sig = null;
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $url = (string) ($asset['browser_download_url'] ?? '');
            if (! str_starts_with($url, $prefix)) {
                continue;
            }
            if (($asset['name'] ?? '') === $zipName) {
                $zip = ['url' => $url, 'size' => (int) ($asset['size'] ?? 0)];
            } elseif (($asset['name'] ?? '') === $zipName.'.sig') {
                $sig = $url;
            }
        }
        if ($zip === null) {
            return ['error' => __('cms.update.err_release_zip', ['version' => $version])];
        }

        return [
            'version' => $version,
            'notes_url' => "https://github.com/{$repo}/releases/tag/{$tag}",
            'zip_url' => $zip['url'],
            'zip_size' => $zip['size'],
            'sig_url' => $sig,
        ];
    }
}
