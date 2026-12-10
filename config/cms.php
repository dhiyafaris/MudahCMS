<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mudah CMS Version & Repository Metadata
    |--------------------------------------------------------------------------
    */
    'version' => '1.1.0',
    'github_url' => 'https://github.com/dhiyafaris/MudahCMS',

    /*
    |--------------------------------------------------------------------------
    | Default Active Theme
    |--------------------------------------------------------------------------
    | Matches a folder name inside /themes (e.g., themes/starter).
    */
    'default_theme' => env('CMS_THEME', 'starter'),

    /*
    |--------------------------------------------------------------------------
    | Themes Directory
    |--------------------------------------------------------------------------
    */
    'themes_path' => base_path('themes'),

    /*
    |--------------------------------------------------------------------------
    | Add-ons Directory (Zero-PHP, Zero-JS Sandboxed Extensions)
    |--------------------------------------------------------------------------
    */
    'addons_path' => base_path('addons'),

    /*
    |--------------------------------------------------------------------------
    | Version History Retention (Automatic Snapshots per Resource)
    |--------------------------------------------------------------------------
    */
    'max_revisions' => 20,

    /*
    |--------------------------------------------------------------------------
    | Direct Public Uploads Directory (cPanel-friendly, zero symlink)
    |--------------------------------------------------------------------------
    */
    'uploads_dir' => 'uploads',

    /*
    |--------------------------------------------------------------------------
    | Allowed Image Upload Extensions & Max Size (KB)
    |--------------------------------------------------------------------------
    */
    'allowed_image_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
    'max_upload_kb' => 5120, // 5 MB

    /*
    |--------------------------------------------------------------------------
    | Supported Admin & System Locales
    |--------------------------------------------------------------------------
    */
    'locales' => [
        'en' => 'English',
        'ms' => 'Bahasa Melayu',
    ],

    /*
    |--------------------------------------------------------------------------
    | Reserved Page Slugs (cannot be used by Custom Pages)
    |--------------------------------------------------------------------------
    */
    'reserved_slugs' => [
        'admin',
        'install',
        'login',
        'logout',
        'news',
        'blog',
        'shop',
        'gallery',
        'links',
        'go',
        'cms-api',
        'cms-forms',
        'cms-shop',
        'cms-assets',
        'theme-assets',
        'uploads',
        'themes',
        'addons',
        'storage',
        'api',
        'up',
    ],
];
