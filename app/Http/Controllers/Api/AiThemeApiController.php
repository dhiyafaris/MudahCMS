<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiApiToken;
use App\Support\Ai\AiThemeSpec;
use App\Support\Cms;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * External AI Theme Connector API (REST + MCP JSON-RPC 2.0).
 *
 * Allows external AI assistants (Claude Desktop, Cursor, Custom GPT, Antigravity, etc.)
 * to read the Mudah CMS Zero-PHP Theme Spec, push validated theme bundles, preview, and publish.
 */
class AiThemeApiController extends Controller
{
    public function spec(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'spec' => AiThemeSpec::toArray(),
        ]);
    }

    public function index(): JsonResponse
    {
        $themes = collect(ThemeManager::all())->map(fn (array $t) => [
            'slug' => $t['slug'],
            'name' => $t['name'],
            'version' => $t['version'],
            'author' => $t['author'],
            'description' => $t['description'],
            'is_active' => $t['is_active'],
            'is_valid' => $t['is_valid'],
            'preview_url' => route('home', ['preview_theme' => $t['slug']]),
        ])->values()->all();

        return response()->json([
            'ok' => true,
            'site_mode' => SiteMode::current(),
            'active_theme' => Cms::activeTheme(),
            'themes' => $themes,
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?: '';
        $theme = ThemeManager::find($slug);
        if (! $theme) {
            return response()->json(['ok' => false, 'error' => 'Theme not found.'], 404);
        }

        $files = [];
        foreach (ThemeManager::listEditableFiles($slug) as $rel) {
            $path = $theme['path'].'/'.$rel;
            if (File::isFile($path)) {
                $files[$rel] = (string) File::get($path);
            }
        }

        return response()->json([
            'ok' => true,
            'theme' => [
                'slug' => $theme['slug'],
                'name' => $theme['name'],
                'version' => $theme['version'],
                'is_active' => $theme['is_active'],
                'is_valid' => $theme['is_valid'],
                'files' => $files,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var AiApiToken|null $token */
        $token = $request->attributes->get('ai_token');
        if ($token && ! $token->hasAbility('themes:write')) {
            return response()->json(['ok' => false, 'error' => 'Token lacks themes:write ability.'], 403);
        }

        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:60'],
            'files' => ['required', 'array', 'min:1'],
            'publish' => ['nullable', 'boolean'],
        ]);

        $publish = (bool) ($validated['publish'] ?? false);
        if ($publish && $token && ! $token->hasAbility('themes:publish')) {
            return response()->json(['ok' => false, 'error' => 'Token lacks themes:publish ability.'], 403);
        }

        $normalizedFiles = [];
        foreach ($validated['files'] as $path => $content) {
            if ($path === 'theme.json' && is_array($content)) {
                $normalizedFiles[$path] = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            } elseif (is_string($path) && is_string($content)) {
                $normalizedFiles[$path] = $content;
            }
        }

        $result = ThemeManager::applyBundle(
            $validated['slug'],
            $normalizedFiles,
            $request->user()?->id,
            $publish
        );

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'slug' => $result['slug'],
                'errors' => $result['errors'],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'slug' => $result['slug'],
            'published' => $result['published'],
            'preview_url' => $result['preview_url'],
            'live_url' => route('home'),
            'message' => $result['published']
                ? "Theme [{$result['slug']}] validated and published live."
                : "Theme [{$result['slug']}] validated and saved as draft.",
        ], 201);
    }

    public function publish(Request $request, string $slug): JsonResponse
    {
        /** @var AiApiToken|null $token */
        $token = $request->attributes->get('ai_token');
        if ($token && ! $token->hasAbility('themes:publish')) {
            return response()->json(['ok' => false, 'error' => 'Token lacks themes:publish ability.'], 403);
        }

        $slug = Str::slug($slug);
        $res = ThemeManager::activate($slug);
        if (! $res['ok']) {
            return response()->json([
                'ok' => false,
                'errors' => $res['errors'],
            ], 422);
        }

        Cms::flushMemoryCache();

        return response()->json([
            'ok' => true,
            'slug' => $slug,
            'live_url' => route('home'),
            'message' => "Theme [{$slug}] is now live.",
        ]);
    }

    /**
     * MCP (Model Context Protocol) JSON-RPC 2.0 endpoint for direct AI agent integration.
     */
    public function mcp(Request $request): JsonResponse
    {
        $id = $request->input('id');
        $method = (string) $request->input('method', '');
        $params = (array) $request->input('params', []);

        if ($method === 'initialize') {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => '2024-11-05',
                    'serverInfo' => [
                        'name' => 'mudah-cms-theme-connector',
                        'version' => '1.0.0',
                    ],
                    'capabilities' => [
                        'tools' => (object) [],
                    ],
                ],
            ]);
        }

        if ($method === 'tools/list') {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => [
                        [
                            'name' => 'get_theme_spec',
                            'description' => 'Read the Mudah CMS Zero-PHP Theme specification, allowed tags, slots, and current site_mode context variables.',
                            'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                        ],
                        [
                            'name' => 'list_themes',
                            'description' => 'List all installed Mudah CMS themes, active theme, and current website concept mode.',
                            'inputSchema' => ['type' => 'object', 'properties' => (object) []],
                        ],
                        [
                            'name' => 'save_theme',
                            'description' => 'Validate through Zero-PHP Security Scanner and save a custom theme bundle (draft or publish live).',
                            'inputSchema' => [
                                'type' => 'object',
                                'required' => ['slug', 'files'],
                                'properties' => [
                                    'slug' => ['type' => 'string', 'description' => 'Lowercase kebab-case theme slug (cannot be "starter")'],
                                    'files' => ['type' => 'object', 'description' => 'Map of file paths (theme.json, templates/layout.html, templates/home.html, assets/css/style.css) to contents'],
                                    'publish' => ['type' => 'boolean', 'description' => 'Set true to publish live immediately, false to save as draft for preview'],
                                ],
                            ],
                        ],
                        [
                            'name' => 'publish_theme',
                            'description' => 'Activate a validated Mudah CMS theme live on the website.',
                            'inputSchema' => [
                                'type' => 'object',
                                'required' => ['slug'],
                                'properties' => [
                                    'slug' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
        }

        if ($method === 'tools/call') {
            $toolName = (string) ($params['name'] ?? '');
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

            $toolPayload = match ($toolName) {
                'get_theme_spec' => ['ok' => true, 'spec' => AiThemeSpec::toArray()],
                'list_themes' => [
                    'ok' => true,
                    'site_mode' => SiteMode::current(),
                    'active_theme' => Cms::activeTheme(),
                    'themes' => array_keys(ThemeManager::all()),
                ],
                'save_theme' => $this->handleMcpSaveTheme($request, $args),
                'publish_theme' => $this->handleMcpPublishTheme($request, $args),
                default => ['ok' => false, 'error' => "Unknown MCP tool: {$toolName}"],
            };

            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'isError' => ! ($toolPayload['ok'] ?? false),
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode($toolPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                        ],
                    ],
                ],
            ]);
        }

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => -32601,
                'message' => "Method not found: {$method}",
            ],
        ], 400);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function handleMcpSaveTheme(Request $request, array $args): array
    {
        /** @var AiApiToken|null $token */
        $token = $request->attributes->get('ai_token');
        if ($token && ! $token->hasAbility('themes:write')) {
            return ['ok' => false, 'error' => 'Token lacks themes:write ability.'];
        }

        $slug = (string) ($args['slug'] ?? '');
        $rawFiles = is_array($args['files'] ?? null) ? $args['files'] : [];
        $publish = (bool) ($args['publish'] ?? false);

        if ($publish && $token && ! $token->hasAbility('themes:publish')) {
            return ['ok' => false, 'error' => 'Token lacks themes:publish ability.'];
        }

        $normalized = [];
        foreach ($rawFiles as $p => $c) {
            if ($p === 'theme.json' && is_array($c)) {
                $normalized[$p] = json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            } elseif (is_string($p) && is_string($c)) {
                $normalized[$p] = $c;
            }
        }

        return ThemeManager::applyBundle($slug, $normalized, $request->user()?->id, $publish);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function handleMcpPublishTheme(Request $request, array $args): array
    {
        /** @var AiApiToken|null $token */
        $token = $request->attributes->get('ai_token');
        if ($token && ! $token->hasAbility('themes:publish')) {
            return ['ok' => false, 'error' => 'Token lacks themes:publish ability.'];
        }

        $slug = Str::slug((string) ($args['slug'] ?? ''));
        $res = ThemeManager::activate($slug);
        Cms::flushMemoryCache();

        return array_merge($res, ['slug' => $slug, 'live_url' => route('home')]);
    }
}
