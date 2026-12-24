<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;

/**
 * Notices when someone else saved Settings or Design while the page was open, the way HasEditVersion
 * does for pages: each form saves all its fields at once, so an old one would put old values back.
 */
final class SettingsVersion
{
    public const SETTINGS = 'settings';

    public const DESIGN = 'design';

    private const GROUPS = [
        self::SETTINGS => ['general', 'contact', 'social', 'seo', 'shop', 'modules', 'notifications', 'security'],
        self::DESIGN => ['design'],
    ];

    /** Single settings of the form kept in a group whose other settings change by themselves. */
    private const KEYS = [
        self::SETTINGS => ['active_theme', 'site_locale', 'client_brand_name', 'lock_section_structure'],
        self::DESIGN => ['active_theme', 'footer_text'],
    ];

    /** Read from the database, not the memory cache: another request may have saved a moment ago. */
    private static function current(string $form, bool $lock = false): string
    {
        $values = Setting::query()->whereIn('group', self::GROUPS[$form])->orWhereIn('key', self::KEYS[$form])
            ->when($lock, fn ($query) => $query->lockForUpdate())->orderBy('key')->pluck('value', 'key')->all();

        return hash_hmac('sha256', (string) json_encode($values), (string) config('app.key'));
    }

    /** See HasEditVersion::formEditVersion(): the version first opened, or the new one after the warning. */
    public static function forForm(string $form, ViewErrorBag $errors): string
    {
        return $errors->has('edit_version') ? self::current($form) : (string) old('edit_version', self::current($form));
    }

    /**
     * Call inside the transaction that saves, so two saves at the same moment cannot both pass. On MySQL
     * the second one waits here for the first; SQLite lets only one write at a time anyway.
     */
    public static function changedSinceOpened(string $form, Request $request): bool
    {
        $opened = $request->input('edit_version');

        return is_string($opened) && $opened !== '' && ! hash_equals(self::current($form, lock: true), $opened);
    }
}
