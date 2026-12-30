<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For forms anyone can send without signing in. A refused form is kept in the session (the site's own
 * database) so it can be filled in again, which must not let strangers store large amounts there.
 */
class LimitGuestInput
{
    /** @param  string  $only  "text" for forms with no lists in them, such as the login page */
    public function handle(Request $request, Closure $next, int $kilobytes, string $only = ''): Response
    {
        // Not every request says how long it is, so what arrived is measured too, field names included.
        $arrived = strlen((string) json_encode($request->input(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        $size = max((int) $request->header('Content-Length'), $arrived);
        abort_if($size > $kilobytes * 1024, 413);
        // Only a form made by hand sends a list here.
        abort_if($only === 'text' && array_filter($request->input(), is_array(...)) !== [], 400);

        return $next($request);
    }
}
