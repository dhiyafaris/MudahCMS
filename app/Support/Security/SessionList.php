<?php

namespace App\Support\Security;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signed-in devices, read from the database session store. Other session drivers keep no
 * per-user list, so everything here quietly does nothing for them.
 */
final class SessionList
{
    public static function available(): bool
    {
        if (config('session.driver') !== 'database') {
            return false;
        }

        try {
            return Schema::hasTable(self::table());
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<array{id: string, ip: string, device: string, last_active: Carbon, current: bool}>
     */
    public static function forUser(User $user, string $currentId): array
    {
        if (! self::available()) {
            return [];
        }

        return DB::table(self::table())
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->limit(50)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'ip' => (string) ($row->ip_address ?? ''),
                'device' => self::describe((string) ($row->user_agent ?? '')),
                'last_active' => Carbon::createFromTimestamp((int) $row->last_activity),
                'current' => hash_equals((string) $row->id, $currentId),
            ])
            ->all();
    }

    /**
     * Ends one of the user's sessions; never the current one. The user's "remember me" token is
     * renewed as well, or that device's remember cookie would sign it straight back in.
     */
    public static function endOne(User $user, string $sessionId, string $currentId): bool
    {
        if (! self::available() || $sessionId === '' || hash_equals($sessionId, $currentId)) {
            return false;
        }

        $ended = DB::table(self::table())
            ->where('id', $sessionId)
            ->where('user_id', $user->id)
            ->delete() > 0;
        if ($ended) {
            $user->setRememberToken(Str::random(60));
            $user->save();
        }

        return $ended;
    }

    public static function endAllFor(User $user): void
    {
        if (self::available()) {
            DB::table(self::table())->where('user_id', $user->id)->delete();
        }
    }

    /** A short "Browser on OS" label; the raw user agent is never shown. */
    public static function describe(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => '',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => '',
        };

        return trim($browser.($browser !== '' && $os !== '' ? ' / ' : '').$os) ?: __('cms.security.device_unknown');
    }

    private static function table(): string
    {
        return (string) config('session.table', 'sessions');
    }
}
