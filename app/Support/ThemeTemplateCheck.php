<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Finds parts of a theme that will come out empty: a page template that uses a name the page
 * never receives, or never shows the page's own content. Nothing is blocked from saving, but a theme
 * with warnings is only made live after the owner confirms it, and AI Studio asks the AI to fix them.
 */
final class ThemeTemplateCheck
{
    /** Lists that only templates/home.html receives. */
    private const HOME_ONLY = [
        'latest_posts', 'blog_posts', 'featured_post', 'other_blog_posts', 'bio_links',
        'gallery_items', 'gallery_categories', 'products', 'product_categories', 'shop',
    ];

    /**
     * What each page must show, and (for single items) the object its fields live under.
     *
     * @var array<string, array{must: string, shows: string, object?: string, fields?: list<string>}>
     */
    private const PAGES = [
        'posts-index' => ['must' => '/\{\{#each\s+posts\s*\}\}/', 'shows' => '{{#each posts}}'],
        'post-show' => [
            'must' => '/\{\{\{\s*post\.body\s*\}\}\}/',
            'shows' => '{{{ post.body }}}',
            'object' => 'post',
            'fields' => ['title', 'body', 'excerpt', 'featured_image', 'published_date', 'author_name', 'category'],
        ],
        'page-show' => [
            'must' => '/\{\{\{\s*page\.body\s*\}\}\}/',
            'shows' => '{{{ page.body }}}',
            'object' => 'page',
            'fields' => ['title', 'body', 'featured_image'],
        ],
    ];

    /**
     * Warnings for every page template of an installed theme. $locale picks the language
     * (AI Studio and AI connectors pass 'en': the AI reads them best in English).
     *
     * @return list<string>
     */
    public static function forTheme(string $slug, ?string $locale = null): array
    {
        return self::forBundle($slug, [], $locale);
    }

    /**
     * Warnings for a theme as it would be after saving $files over it: each template comes from
     * $files, else the theme's own file, else starter's (a theme without the page uses starter's).
     *
     * @param  array<string, string>  $files
     * @return list<string>
     */
    public static function forBundle(string $slug, array $files, ?string $locale = null): array
    {
        $warnings = [];
        foreach (['layout', 'home', ...array_keys(self::PAGES)] as $page) {
            $file = 'templates/'.$page.'.html';
            // A file the bundle leaves out comes from the theme as it is, then from starter.
            $content = $files[$file] ?? null;
            foreach ([$slug, 'starter'] as $theme) {
                $path = ThemeManager::themesPath().'/'.$theme.'/'.$file;
                if ($content === null && File::isFile($path)) {
                    $content = (string) File::get($path);
                }
            }
            if ($content !== null) {
                array_push($warnings, ...self::forFile($file, $content, $locale));
            }
        }

        return $warnings;
    }

    /**
     * Warnings for one theme file (anything that isn't a page template has none).
     *
     * @return list<string>
     */
    public static function forFile(string $file, string $content, ?string $locale = null): array
    {
        if (! preg_match('#^templates/([a-z-]+)\.html$#', $file, $m)) {
            return [];
        }
        if ($m[1] === 'layout') {
            return self::forLayout($file, $content, $locale);
        }
        $page = $m[1];
        $warnings = [];

        // Every name used at the start of a tag: {{ x }}, {{{ x.y }}}, {{#each x}}, {{#if x}} ...
        preg_match_all('/\{\{\{?\s*(?:[#\/]?(?:each|if|unless)\s+)?([a-z_]+)(?:\.[a-z_]+)?/', $content, $used);
        $names = array_unique($used[1]);

        foreach ($names as $name) {
            if ($name === 'slot') {
                $warnings[] = __('cms.studio.check_slot', ['file' => $file], $locale);
            } elseif ($page !== 'home' && in_array($name, self::HOME_ONLY, true)) {
                $warnings[] = __('cms.studio.check_home_only', ['file' => $file, 'name' => $name], $locale);
            }
        }

        $rules = self::PAGES[$page] ?? null;
        if ($rules === null) {
            return $warnings;
        }

        if (! preg_match($rules['must'], $content)) {
            $warnings[] = __('cms.studio.check_missing', ['file' => $file, 'shows' => $rules['shows']], $locale);
        }

        // Fields of the page's own item used without "post." / "page." (outside loops, where they
        // belong to the loop's items instead).
        if (isset($rules['object'])) {
            $outsideLoops = $content;
            do {
                $before = $outsideLoops;
                $outsideLoops = (string) preg_replace('/\{\{#each\b[^}]*\}\}(?:(?!\{\{#each\b).)*?\{\{\/each\}\}/s', '', $outsideLoops);
            } while ($outsideLoops !== $before);

            preg_match_all('/\{\{\{?\s*(?:#(?:if|unless)\s+)?([a-z_]+)\s*\}?\}\}/', $outsideLoops, $bare);
            foreach (array_unique($bare[1]) as $name) {
                if (in_array($name, $rules['fields'], true)) {
                    $warnings[] = __('cms.studio.check_bare', ['file' => $file, 'name' => $name, 'object' => $rules['object']], $locale);
                }
            }
        }

        return $warnings;
    }

    /** Places the layout must leave open: every page's content, and where add-ons and the CMS add their parts. */
    private const LAYOUT_SLOTS = [
        'content' => 'check_layout_content',
        'head' => 'check_layout_slot',
        'body_end' => 'check_layout_slot',
    ];

    /** @return list<string> */
    private static function forLayout(string $file, string $content, ?string $locale): array
    {
        $warnings = [];
        foreach (self::LAYOUT_SLOTS as $slot => $key) {
            // Triple braces: with two, the HTML would be shown as text.
            if (! preg_match('/\{\{\{\s*slot\.'.$slot.'\s*\}\}\}/', $content)) {
                $warnings[] = __('cms.studio.'.$key, ['file' => $file, 'shows' => '{{{ slot.'.$slot.' }}}'], $locale);
            }
        }

        return $warnings;
    }
}
