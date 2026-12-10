<?php

namespace App\Http\Middleware;

use App\Models\AiApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates external AI clients (REST / MCP) using SHA-256 hashed Bearer tokens
 * issued by an active Super Admin.
 */
class AuthenticateAiToken
{
    public function handle(Request $request, Closure $next, ?string $requiredAbility = null): Response
    {
        $bearer = (string) ($request->bearerToken() ?? '');
        if ($bearer === '') {
            return response()->json([
                'ok' => false,
                'error' => 'Missing Bearer API token.',
            ], 401);
        }

        $token = AiApiToken::findByPlainText($bearer);
        if (! $token || ! $token->isValid()) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid, revoked, or expired AI API token.',
            ], 401);
        }

        if ($requiredAbility !== null && ! $token->hasAbility($requiredAbility)) {
            return response()->json([
                'ok' => false,
                'error' => "Token does not have required ability [{$requiredAbility}].",
            ], 403);
        }

        $token->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('ai_token', $token);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }
}
