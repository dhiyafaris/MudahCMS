<?php

use App\Http\Controllers\Api\AiThemeApiController;
use App\Support\ExtensionSlug;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| External AI Theme Connector API (REST + MCP JSON-RPC 2.0)
|--------------------------------------------------------------------------
| Authenticated via Super Admin SHA-256 Bearer tokens (ai.token middleware).
*/
Route::prefix('ai/v1')
    ->name('api.ai.')
    ->middleware(['throttle:30,1,ai-api', 'ai.token']) // throttle first, so token guessing is rate-limited too
    ->group(function () {
        Route::get('/theme-spec', [AiThemeApiController::class, 'spec'])->name('spec');
        Route::get('/themes', [AiThemeApiController::class, 'index'])->name('themes.index');
        Route::get('/themes/{slug}', [AiThemeApiController::class, 'show'])->where('slug', ExtensionSlug::PATTERN)->name('themes.show');
        Route::post('/themes', [AiThemeApiController::class, 'store'])->name('themes.store');
        Route::post('/themes/{slug}/publish', [AiThemeApiController::class, 'publish'])->where('slug', ExtensionSlug::PATTERN)->name('themes.publish');

        // Model Context Protocol (MCP) JSON-RPC 2.0 endpoint
        Route::post('/mcp', [AiThemeApiController::class, 'mcp'])->name('mcp');
    });
