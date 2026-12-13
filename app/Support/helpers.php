<?php

use App\Support\Cms;
use Illuminate\Support\HtmlString;

if (! function_exists('cms_setting')) {
    function cms_setting(string $key, mixed $default = null): mixed
    {
        return Cms::setting($key, $default);
    }
}

if (! function_exists('cms_text')) {
    function cms_text(string $key, string $default = ''): string
    {
        return Cms::text($key, $default);
    }
}

if (! function_exists('cms_richtext')) {
    function cms_richtext(string $key, string $default = ''): HtmlString
    {
        return Cms::richtext($key, $default);
    }
}

if (! function_exists('cms_image')) {
    function cms_image(string $key, string $default = ''): string
    {
        return Cms::image($key, $default);
    }
}

if (! function_exists('cms_attr')) {
    function cms_attr(string $key, string $type = 'text', ?string $label = null, ?string $pageGroup = null): HtmlString
    {
        return Cms::attr($key, $type, $label, $pageGroup);
    }
}

if (! function_exists('cms_theme_asset')) {
    function cms_theme_asset(string $path): string
    {
        return Cms::themeAsset($path);
    }
}

if (! function_exists('cms_whatsapp_url')) {
    function cms_whatsapp_url(?string $number = null, ?string $message = null): ?string
    {
        return Cms::whatsappUrl($number, $message);
    }
}

if (! function_exists('cms_icon')) {
    function cms_icon(string $name, int $size = 16, string $class = 'cms-ico'): string
    {
        return \App\Support\Icons::svg($name, $size, $class);
    }
}

if (! function_exists('cms_csp_nonce')) {
    /** Nonce for inline <script> blocks in Blade views (see App\Support\Security\Csp). */
    function cms_csp_nonce(): string
    {
        return \App\Support\Security\Csp::nonce();
    }
}

if (! function_exists('cms_asset')) {
    function cms_asset(string $path): string
    {
        $clean = ltrim($path, '/');
        $full = public_path($clean);
        $ver = is_file($full) ? (string) filemtime($full) : (string) config('cms.version', '1.1.3');

        return asset($clean).'?v='.$ver;
    }
}
