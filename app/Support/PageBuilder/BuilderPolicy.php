<?php

namespace App\Support\PageBuilder;

use App\Models\User;
use App\Support\Cms;
use App\Support\SiteMode;

/**
 * The page-builder rules every write path shares (builder save, blueprints, revision
 * restore), so an Editor can't get around the Super Admin's choices through a side door.
 */
final class BuilderPolicy
{
    /** Section types that need an admin module turned on. */
    private const MODULE_FOR_SECTION = [
        'products' => 'shop',
        'gallery' => 'gallery',
        'link_list' => 'bio_links',
        'latest_news' => 'blog',
    ];

    public static function isStructureLockedFor(?User $user): bool
    {
        if (! $user || $user->isSuperAdmin()) {
            return false;
        }

        return Cms::setting('lock_section_structure', '0') === '1';
    }

    /**
     * Clean incoming sections; under the Client Structure Lock keep the page's
     * current sections and styling and take only content changes.
     *
     * @param  array<int, mixed>  $incoming
     * @param  list<array<string, mixed>>  $baseline  the page's current sections
     * @return list<array<string, mixed>>
     */
    public static function prepareSections(?User $user, array $incoming, array $baseline): array
    {
        $clean = SectionCatalog::sanitizeSections($incoming);

        return self::isStructureLockedFor($user)
            ? SectionCatalog::mergeContentOnly($baseline, $clean)
            : $clean;
    }

    /**
     * Turn on the modules a Super Admin's sections need. Editors never switch modules
     * on: a section for a disabled module simply shows nothing until a Super Admin enables it.
     *
     * @param  list<array<string, mixed>>  $sections
     */
    public static function enableModulesFor(?User $user, array $sections): void
    {
        if (! $user?->isSuperAdmin()) {
            return;
        }

        $changed = false;
        foreach ($sections as $section) {
            $module = self::MODULE_FOR_SECTION[(string) ($section['type'] ?? '')] ?? null;
            if ($module !== null && ! Cms::moduleEnabled($module)) {
                Cms::setSetting('module_'.$module, '1', 'modules');
                $changed = true;
            }
        }

        if ($changed) {
            Cms::flushMemoryCache();
        }
    }

    /**
     * Sample products, gallery items and posts for a starter blueprint. Visitors see them at once, so
     * they wait until a Super Admin saves a page that still has the blueprint's product, gallery,
     * link or news section.
     *
     * @param  list<array<string, mixed>>  $savedSections
     */
    public static function seedSampleDataFor(?User $user, string $blueprint, array $savedSections): void
    {
        if (self::addsSampleData($user, $blueprint)
            && array_intersect(self::moduleSections(SectionCatalog::blueprint($blueprint)), self::moduleSections($savedSections)) !== []) {
            SiteMode::seedSampleDataForMode($blueprint);
        }
    }

    public static function addsSampleData(?User $user, string $blueprint): bool
    {
        return (bool) $user?->isSuperAdmin() && SiteMode::exists($blueprint)
            && self::moduleSections(SectionCatalog::blueprint($blueprint)) !== [];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<string>
     */
    private static function moduleSections(array $sections): array
    {
        return array_values(array_intersect(array_column($sections, 'type'), array_keys(self::MODULE_FOR_SECTION)));
    }
}
