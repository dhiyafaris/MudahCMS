<?php

namespace App\Support\Security;

/**
 * Cleans error text before it is shown on screen or written to a log: connection errors
 * from the HTTP client include the full request URL, which can carry an API key or bot token.
 */
final class SecretScrubber
{
    /**
     * @param  list<string>  $secrets  known secret values to mask wherever they appear
     */
    public static function clean(string $message, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if (strlen($secret) >= 6) {
                $message = str_replace([$secret, rawurlencode($secret)], '[hidden]', $message);
            }
        }

        // Drop every URL (scheme://...), keeping just the host so the error still says where it failed.
        $message = (string) preg_replace_callback(
            '#\b[a-z][a-z0-9+.-]*://[^\s"\'<>]+#i',
            fn (array $m) => '['.(parse_url($m[0], PHP_URL_HOST) ?: 'url').']',
            $message
        );

        return mb_substr($message, 0, 500);
    }
}
