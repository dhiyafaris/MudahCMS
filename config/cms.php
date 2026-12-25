<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mudah CMS Version & Repository Metadata
    |--------------------------------------------------------------------------
    */
    'version' => '1.1.8',
    'github_url' => 'https://github.com/dhiyafaris/MudahCMS',

    /*
    |--------------------------------------------------------------------------
    | One-Click Updates
    |--------------------------------------------------------------------------
    | Releases come only from this GitHub repository, and an upgrade ZIP is installed only
    | when its signature matches this public key (the private key is a GitHub Actions secret).
    */
    'update_repository' => 'dhiyafaris/MudahCMS',
    'update_public_key' => resource_path('update-key.pem'),
    // The daily check for a new version. Site owners have their own switch in Settings > Notifications.
    'update_alerts' => (bool) env('CMS_UPDATE_ALERTS', true),

    /*
    |--------------------------------------------------------------------------
    | Backups to Dropbox
    |--------------------------------------------------------------------------
    | The public App key of the Mudah CMS Dropbox app, the same on every site. It is not a secret:
    | owners still allow access in their own Dropbox. Use your own app with CMS_DROPBOX_APP_KEY
    | (type App folder, permissions files.metadata.read, files.content.read and files.content.write),
    | or leave that empty to hide Dropbox.
    */
    'dropbox_app_key' => env('CMS_DROPBOX_APP_KEY', '7j5umcn4awte9l9'),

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
    | Trusted Proxies (Cloudflare / host load balancer)
    |--------------------------------------------------------------------------
    | Empty (default): visitor IPs are taken as-is. Behind Cloudflare set
    | TRUSTED_PROXIES=cloudflare; behind another proxy list its IPs/ranges,
    | comma separated (they can be combined: "cloudflare,10.0.0.5").
    | Only set this when a proxy really sits in front of the site: otherwise
    | visitors could fake their IP and slip past login lockouts.
    */
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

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
