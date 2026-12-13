<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Release ZIPs ship without an APP_KEY. On the first request, create this site's
 * own key; if .env can't be written, stop with instructions instead of running keyless.
 */
class EnsureAppKey
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::ensureAppKey()) {
            return $next($request);
        }

        return self::failureResponse();
    }

    public static function failureResponse(): Response
    {
        return response(
            '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Mudah CMS</title></head>'
            .'<body style="font-family:system-ui,sans-serif;max-width:640px;margin:60px auto;padding:0 20px;line-height:1.6;">'
            .'<h1>'.e(__('cms.install.key_missing_title')).'</h1>'
            .'<p>'.e(__('cms.install.key_missing_body')).'</p>'
            .'</body></html>',
            503,
            ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']
        );
    }
}
