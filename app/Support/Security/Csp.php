<?php

namespace App\Support\Security;

use Illuminate\Support\Str;

/**
 * Site-wide Content Security Policy. Scripts run only from this site's own files or from an
 * inline <script> carrying this request's nonce, so script injected into content can't run.
 * Theme JS is trusted: files under theme-assets/ load as 'self', and <script> tags written in
 * a theme's own templates get the nonce added automatically (see withNonce()).
 */
final class Csp
{
    private const ATTRIBUTE = 'cms_csp_nonce';

    public static function nonce(): string
    {
        $request = request();
        $nonce = $request->attributes->get(self::ATTRIBUTE);
        if (! is_string($nonce)) {
            $nonce = Str::random(32);
            $request->attributes->set(self::ATTRIBUTE, $nonce);
        }

        return $nonce;
    }

    /**
     * The builder shows its preview in a srcdoc iframe, which inherits the builder page's
     * policy, so the preview must be rendered with that page's nonce.
     */
    public static function adoptNonce(?string $nonce): void
    {
        if (is_string($nonce) && preg_match('/^[A-Za-z0-9]{32}$/', $nonce)) {
            request()->attributes->set(self::ATTRIBUTE, $nonce);
        }
    }

    /** Add the nonce to every <script> tag written in a trusted template (not to rendered content). */
    public static function withNonce(string $template): string
    {
        return (string) preg_replace('/<script\b(?![^>]*\bnonce\s*=)/i', '<script nonce="'.self::nonce().'"', $template);
    }

    public static function header(): string
    {
        $nonce = self::nonce();

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'unsafe-inline' https:",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data: https:",
            "media-src 'self' https:",
            "connect-src 'self'",
            "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com https://player.vimeo.com",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
