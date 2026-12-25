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

if (! function_exists('cms_ticked')) {
    /**
     * Whether a form's tick box is on. Browsers don't send unticked boxes, so when a form comes back
     * after a failed save, a missing one means unticked. $sentWith is a field that form always sends.
     */
    function cms_ticked(string $name, mixed $saved, string $sentWith): bool
    {
        return (bool) (array_key_exists($sentWith, session()->getOldInput()) ? old($name) : $saved);
    }
}

if (! function_exists('cms_query')) {
    /** Text from the web address. A list (?q[]=x) counts as empty instead of breaking the page. */
    function cms_query(string $name): string
    {
        $value = request()->query($name);

        return is_scalar($value) ? trim((string) $value) : '';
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
        $ver = is_file($full) ? (string) filemtime($full) : (string) config('cms.version');

        return asset($clean).'?v='.$ver;
    }
}
