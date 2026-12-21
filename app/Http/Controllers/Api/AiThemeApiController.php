<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiApiToken;
use App\Support\Ai\AiThemeSpec;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\ExtensionSlug;
use App\Support\SiteMode;
use App\Support\ThemeManager;
use App\Support\ThemeTemplateCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * External AI Theme Connector API (REST + MCP JSON-RPC 2.0).
 *
 * Allows external AI assistants (Claude Desktop, Cursor, Custom GPT, Antigravity, etc.)
 * to read the Mudah CMS Zero-PHP Theme Spec, push validated theme bundles, preview, and publish.
 * Every action checks the token's abilities: themes:read, themes:write, themes:publish.
 */
class AiThemeApiController extends Controller
{
    private const MCP_PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function spec(Request $request): JsonResponse
    {
        if ($denied = $this->denyUnless($request, 'themes:read')) {
            return $denied;
        }

        return response()->json(['ok' => true, 'spec' => AiThemeSpec::toArray()]);
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyUnless($request, 'themes:read')) {
            return $denied;
        }

        $themes = collect($this->visibleThemes($request))->map(fn (array $t) => [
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

    public function show(Request $request, string $slug): JsonResponse
    {
        if ($denied = $this->denyUnless($request, 'themes:read')) {
            return $denied;
        }

        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?: '';
        if ($denied = $this->slugError($request, $slug)) {
            return response()->json(['ok' => false, 'error' => $denied], 403);
        }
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
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:60'],
            'files' => ['required', 'array', 'min:1', 'max:'.ExtensionSecurityScanner::MAX_BUNDLE_FILES],
            'publish' => ['nullable', 'boolean'],
        ]);

        $result = $this->saveBundle($request, $validated['slug'], $validated['files'], (bool) ($validated['publish'] ?? false));

        if (isset($result['denied'])) {
            return response()->json(['ok' => false, 'error' => $result['denied']], 403);
        }

        if (! $result['ok']) {
            return response()->json(['ok' => false, 'slug' => $result['slug'], 'errors' => $result['errors']], 422);
        }

        return response()->json([
            'ok' => true,
            'slug' => $result['slug'],
            'published' => $result['published'],
            'preview_url' => $result['preview_url'],
            'warnings' => $result['warnings'] ?? [],
            'live_url' => route('home'),
            'message' => match (true) {
                $result['published'] => "Theme [{$result['slug']}] validated and published live.",
                (bool) ($result['held_back'] ?? false) => "Theme [{$result['slug']}] saved as draft, not published: fix the warnings, then publish again.",
                default => "Theme [{$result['slug']}] validated and saved as draft.",
            },
        ], 201);
    }

    public function publish(Request $request, string $slug): JsonResponse
    {
        $res = $this->activateTheme($request, $slug);
        if (isset($res['denied'])) {
            return response()->json(['ok' => false, 'error' => $res['denied']], 403);
        }
        if (! $res['ok']) {
            return response()->json(['ok' => false, 'errors' => $res['errors']], 422);
        }

        return response()->json([
            'ok' => true,
            'slug' => $res['slug'],
            'live_url' => route('home'),
            'message' => "Theme [{$res['slug']}] is now live.",
        ]);
    }

    /**
     * MCP (Model Context Protocol) endpoint: JSON-RPC 2.0 over HTTP, single messages or batches.
     */
    public function mcp(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload)) {
            return response()->json(self::rpcError(null, -32700, 'Parse error: body must be a JSON-RPC 2.0 object or batch.'));
        }

        if (array_is_list($payload)) {
            if ($payload === []) {
                return response()->json(self::rpcError(null, -32600, 'Invalid Request: empty batch.'));
            }

            $replies = [];
            foreach (array_slice($payload, 0, 20) as $message) {
                $reply = $this->handleRpc($request, $message);
                if ($reply !== null) {
                    $replies[] = $reply;
                }
            }

            return $replies === [] ? response()->noContent(202) : response()->json($replies);
        }

        $reply = $this->handleRpc($request, $payload);

        // Notifications (no "id") get no JSON-RPC reply.
        return $reply === null ? response()->noContent(202) : response()->json($reply);
    }

    /**
     * @return array<string, mixed>|null null for notifications
     */
    private function handleRpc(Request $request, mixed $message): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return self::rpcError(is_array($message) ? ($message['id'] ?? null) : null, -32600, 'Invalid Request.');
        }

        $isNotification = ! array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        $method = $message['method'];
        $params = $message['params'] ?? [];
        if (! is_array($params)) {
            return $isNotification ? null : self::rpcError($id, -32602, 'Invalid params: "params" must be an object.');
        }

        if ($isNotification) {
            // e.g. notifications/initialized, notifications/cancelled: acknowledged, nothing to return.
            return null;
        }

        return match ($method) {
            'initialize' => self::rpcResult($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::MCP_PROTOCOL_VERSIONS, true)
                    ? $params['protocolVersion']
                    : self::MCP_PROTOCOL_VERSIONS[0],
                'serverInfo' => ['name' => 'mudah-cms-theme-connector', 'version' => (string) config('cms.version')],
                'capabilities' => ['tools' => (object) []],
            ]),
            'ping' => self::rpcResult($id, (object) []),
            'tools/list' => self::rpcResult($id, ['tools' => self::mcpTools()]),
            'tools/call' => $this->callTool($request, $id, $params),
            default => self::rpcError($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function callTool(Request $request, mixed $id, array $params): array
    {
        $toolName = $params['name'] ?? null;
        $args = $params['arguments'] ?? [];
        if (! is_string($toolName) || ! is_array($args)) {
            return self::rpcError($id, -32602, 'Invalid params: "name" (string) and "arguments" (object) are required.');
        }

        $readOnly = in_array($toolName, ['get_theme_spec', 'list_themes'], true);
        if ($readOnly && ($denied = $this->abilityError($request, 'themes:read'))) {
            $toolPayload = ['ok' => false, 'error' => $denied];
        } else {
            $toolPayload = match ($toolName) {
                'get_theme_spec' => ['ok' => true, 'spec' => AiThemeSpec::toArray()],
                'list_themes' => [
                    'ok' => true,
                    'site_mode' => SiteMode::current(),
                    'active_theme' => Cms::activeTheme(),
                    'themes' => array_keys($this->visibleThemes($request)),
                ],
                'save_theme' => $this->saveBundle(
                    $request,
                    (string) ($args['slug'] ?? ''),
                    is_array($args['files'] ?? null) ? $args['files'] : [],
                    (bool) ($args['publish'] ?? false)
                ),
                'publish_theme' => array_merge($this->activateTheme($request, (string) ($args['slug'] ?? '')), ['live_url' => route('home')]),
                default => null,
            };
        }

        if ($toolPayload === null) {
            return self::rpcError($id, -32602, "Unknown tool: {$toolName}");
        }

        if (isset($toolPayload['denied'])) {
            $toolPayload = ['ok' => false, 'error' => $toolPayload['denied']];
        }

        return self::rpcResult($id, [
            'isError' => ! ($toolPayload['ok'] ?? false),
            'content' => [[
                'type' => 'text',
                'text' => json_encode($toolPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ]],
        ]);
    }

    /**
     * Shared by REST and MCP. Writing into the theme that is live right now changes the public
     * site, so it needs the same themes:publish ability as publishing.
     *
     * @param  array<array-key, mixed>  $rawFiles
     * @return array<string, mixed>
     */
    private function saveBundle(Request $request, string $slug, array $rawFiles, bool $publish): array
    {
        if ($denied = $this->abilityError($request, 'themes:write')) {
            return ['ok' => false, 'denied' => $denied];
        }

        $slug = ExtensionSlug::normalize($slug);
        if ($denied = $this->slugError($request, $slug)) {
            return ['ok' => false, 'denied' => $denied];
        }

        $touchesLiveTheme = $slug !== '' && $slug === Cms::activeTheme();
        if (($publish || $touchesLiveTheme) && ($denied = $this->abilityError($request, 'themes:publish'))) {
            return ['ok' => false, 'denied' => $touchesLiveTheme
                ? 'This theme is live. Changing it needs a token with the themes:publish ability; save under a new slug to make a draft instead.'
                : $denied];
        }

        $files = [];
        foreach ($rawFiles as $path => $content) {
            if ($path === 'theme.json' && is_array($content)) {
                $files[$path] = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            } elseif (is_string($path) && is_string($content)) {
                $files[$path] = $content;
            }
        }

        return ThemeManager::applyBundle($slug, $files, $request->user()?->id, $publish);
    }

    /** @return array<string, mixed> */
    private function activateTheme(Request $request, string $slug): array
    {
        if ($denied = $this->abilityError($request, 'themes:publish')) {
            return ['ok' => false, 'denied' => $denied];
        }

        $slug = ExtensionSlug::normalize($slug);
        if ($denied = $this->slugError($request, $slug)) {
            return ['ok' => false, 'denied' => $denied];
        }
        // Already the live theme (its known problems were accepted when it was activated): nothing to do.
        if ($slug === Cms::activeTheme()) {
            return ['ok' => true, 'slug' => $slug, 'errors' => []];
        }
        $warnings = ThemeTemplateCheck::forTheme($slug, 'en');
        if ($warnings !== []) {
            return [
                'ok' => false,
                'slug' => $slug,
                'errors' => array_merge(
                    ['Not published: these parts would come out empty for visitors. Fix them with save_theme, or ask the site owner to activate the theme in Admin > Themes.'],
                    $warnings
                ),
            ];
        }

        $res = ThemeManager::activate($slug);
        Cms::flushMemoryCache();

        return array_merge($res, ['slug' => $slug]);
    }

    private function abilityError(Request $request, string $ability): ?string
    {
        /** @var AiApiToken|null $token */
        $token = $request->attributes->get('ai_token');

        return $token && $token->hasAbility($ability) ? null : "Token lacks {$ability} ability.";
    }

    /**
     * The themes this token may see: a token limited to some slugs only lists those.
     *
     * @return array<string, array<string, mixed>>
     */
    private function visibleThemes(Request $request): array
    {
        return array_filter(ThemeManager::all(), fn (array $theme, int|string $slug) => $this->slugError($request, (string) $slug) === null, ARRAY_FILTER_USE_BOTH);
    }

    private function slugError(Request $request, string $slug): ?string
    {
        /** @var AiApiToken|null $token */
        $token = $request->attributes->get('ai_token');

        return $token && $token->allowsSlug($slug) ? null : "This token is limited to other theme slugs and cannot use [{$slug}].";
    }

    private function denyUnless(Request $request, string $ability): ?JsonResponse
    {
        $error = $this->abilityError($request, $ability);

        return $error === null ? null : response()->json(['ok' => false, 'error' => $error], 403);
    }

    /** @return array<string, mixed> */
    private static function rpcResult(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /** @return array<string, mixed> */
    private static function rpcError(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /** @return list<array<string, mixed>> */
    private static function mcpTools(): array
    {
        return [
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
                'description' => 'Validate through the Zero-PHP Security Scanner and save a custom theme bundle (draft, or publish live). No JavaScript: templates, CSS and theme.json only.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['slug', 'files'],
                    'properties' => [
                        'slug' => ['type' => 'string', 'description' => 'Lowercase kebab-case theme slug (cannot be a built-in theme: '.implode(', ', ThemeManager::BUILT_IN).')'],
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
                    'properties' => ['slug' => ['type' => 'string']],
                ],
            ],
        ];
    }
}
