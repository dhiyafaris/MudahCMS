<?php

namespace App\Support\Ai;

use App\Support\Cms;
use App\Support\Security\SecretScrubber;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Zero-SDK BYOK (Bring Your Own Key) HTTP Client supporting Gemini, OpenAI,
 * Anthropic Claude, OpenRouter, and any OpenAI-Compatible API endpoint.
 */
class AiThemeClient
{
    public const PROVIDER_GEMINI = 'gemini';

    public const PROVIDER_OPENAI = 'openai';

    public const PROVIDER_ANTHROPIC = 'anthropic';

    public const PROVIDER_OPENROUTER = 'openrouter';

    public const PROVIDER_OPENAI_COMPATIBLE = 'openai_compatible';

    private const TIMEOUT_SECONDS = 180;

    /** Seconds the current call may take: complete() sets it every time. */
    private static int $timeout = self::TIMEOUT_SECONDS;

    /** Ollama on the same computer, used when no custom endpoint is filled in. */
    private const LOCAL_ENDPOINT = 'http://localhost:11434/v1/chat/completions';

    /**
     * @return array<string, array{label: string, default_model: string, endpoint: string}>
     */
    public static function providers(): array
    {
        return [
            self::PROVIDER_GEMINI => [
                'label' => 'Google Gemini',
                'default_model' => 'gemini-3.5-flash-lite',
                'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
            ],
            self::PROVIDER_OPENAI => [
                'label' => 'OpenAI (GPT)',
                'default_model' => 'gpt-6-luna',
                'endpoint' => 'https://api.openai.com/v1/chat/completions',
            ],
            self::PROVIDER_ANTHROPIC => [
                'label' => 'Anthropic Claude',
                'default_model' => 'claude-sonnet-5-6',
                'endpoint' => 'https://api.anthropic.com/v1/messages',
            ],
            self::PROVIDER_OPENROUTER => [
                'label' => 'OpenRouter (Multi-Model)',
                'default_model' => 'google/gemini-3.5-flash-lite',
                'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
            ],
            self::PROVIDER_OPENAI_COMPATIBLE => [
                'label' => 'Custom OpenAI-Compatible (Groq / DeepSeek / Ollama)',
                'default_model' => 'openai/gpt-oss-120b',
                'endpoint' => '',
            ],
        ];
    }

    /**
     * Without a new key the saved one stays, but only for the provider and address it was saved for:
     * it is removed when either changes, so one provider's key never reaches another.
     *
     * @return bool True when the saved key was removed for that reason.
     */
    public static function saveConfig(string $provider, string $model, ?string $apiKey, ?string $baseUrl = null, bool $clearKey = false): bool
    {
        $providers = self::providers();
        if (! array_key_exists($provider, $providers)) {
            $provider = self::PROVIDER_GEMINI;
        }

        $newKey = trim((string) $apiKey);
        $keyRemoved = ! $clearKey && $newKey === '' && self::configSummary()['has_key'] && ! self::savedKeyIsFor($provider, (string) $baseUrl);

        $cleanModel = trim($model);
        if ($provider === self::PROVIDER_GEMINI) {
            $cleanModel = ltrim((string) preg_replace('#^models/#i', '', $cleanModel), '/');
        }

        Cms::setSetting('ai_provider', $provider, 'ai');
        Cms::setSetting('ai_model', $cleanModel !== '' ? $cleanModel : $providers[$provider]['default_model'], 'ai');
        Cms::setSetting('ai_base_url', trim((string) ($baseUrl ?? '')), 'ai');

        if ($clearKey || $keyRemoved) {
            Cms::setSetting('ai_api_key_enc', '', 'ai');
        } elseif ($newKey !== '') {
            Cms::setSetting('ai_api_key_enc', Crypt::encryptString($newKey), 'ai');
        }

        Cms::flushMemoryCache();

        return $keyRemoved;
    }

    private static function savedKeyIsFor(string $provider, string $baseUrl): bool
    {
        $saved = self::configSummary();

        return $provider === $saved['provider']
            && ($provider !== self::PROVIDER_OPENAI_COMPATIBLE || self::chatEndpoint($baseUrl) === self::chatEndpoint($saved['base_url']));
    }

    /** The address to send chats to. Many services only show their base address, so the rest is added. */
    private static function chatEndpoint(string $baseUrl): string
    {
        $url = rtrim(trim($baseUrl), '/');
        if ($url === '') {
            return self::LOCAL_ENDPOINT;
        }

        return preg_match('#^/?$|/(v\d+\w*|openai)$#', (string) parse_url($url, PHP_URL_PATH)) ? $url.'/chat/completions' : $url;
    }

    /**
     * @return array{provider: string, model: string, base_url: string, has_key: bool}
     */
    public static function configSummary(): array
    {
        $providers = self::providers();
        $provider = (string) Cms::setting('ai_provider', self::PROVIDER_GEMINI);
        if (! array_key_exists($provider, $providers)) {
            $provider = self::PROVIDER_GEMINI;
        }

        return [
            'provider' => $provider,
            'model' => (string) Cms::setting('ai_model', $providers[$provider]['default_model']),
            'base_url' => (string) Cms::setting('ai_base_url', ''),
            'has_key' => self::decryptedApiKey() !== '',
        ];
    }

    public static function decryptedApiKey(): string
    {
        $enc = (string) Cms::setting('ai_api_key_enc', '');
        if ($enc === '') {
            return '';
        }

        try {
            return Crypt::decryptString($enc);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Send system + user prompt to the configured BYOK AI provider and return raw text response.
     */
    public static function complete(string $systemPrompt, string $userPrompt, bool $expectJson = true, int $timeout = self::TIMEOUT_SECONDS): string
    {
        self::$timeout = $timeout;
        $cfg = self::configSummary();
        $apiKey = self::decryptedApiKey();

        if ($apiKey === '' && $cfg['provider'] !== self::PROVIDER_OPENAI_COMPATIBLE) {
            throw new RuntimeException('No AI API key configured. Please save your provider API key first.');
        }

        try {
            try {
                return self::callProvider($cfg, $apiKey, $systemPrompt, $userPrompt, $expectJson);
            } catch (AiModelUnavailableException $e) {
                $replacement = self::replacementModel($cfg, $e->getMessage());
                if ($replacement === null) {
                    throw $e;
                }

                try {
                    $text = self::callProvider(['model' => $replacement] + $cfg, $apiKey, $systemPrompt, $userPrompt, $expectJson);
                } catch (Throwable $second) {
                    throw new AiModelUnavailableException($e->getMessage().' '.__('cms.ai.model_retry_failed', ['model' => $replacement, 'error' => $second->getMessage()]));
                }
                Cms::setSetting('ai_model', $replacement, 'ai');
                Cms::flushMemoryCache();
                session()->flash('ai_model_switched', __('cms.ai.model_switched', ['old' => $cfg['model'], 'new' => $replacement]));

                return $text;
            }
        } catch (Throwable $e) {
            // Errors are shown in the admin and may be logged: never let the key or full URL through.
            $message = SecretScrubber::clean($e->getMessage(), [$apiKey]);
            if ($e instanceof AiModelUnavailableException) {
                $message .= ' '.__('cms.ai.model_gone_hint');
            }

            throw new RuntimeException($message, 0, $e);
        }
    }

    /**
     * The models the provider offers right now that can write text, newest first where it says so.
     * A blank key means the saved one, which only ever goes to the provider and address it was saved for.
     *
     * @return list<string>
     */
    public static function availableModels(string $provider, ?string $apiKey = null, ?string $baseUrl = null): array
    {
        $baseUrl = (string) $baseUrl;
        $apiKey = trim((string) $apiKey);
        $custom = $provider === self::PROVIDER_OPENAI_COMPATIBLE;
        if ($apiKey === '' && self::savedKeyIsFor($provider, $baseUrl)) {
            $apiKey = self::decryptedApiKey();
        }
        if ($apiKey === '' && ! $custom && $provider !== self::PROVIDER_OPENROUTER) {
            throw new RuntimeException(__('cms.ai.models_need_key'));
        }

        $request = Http::timeout(20)->acceptJson();
        [$url, $request] = match ($provider) {
            self::PROVIDER_GEMINI => ['https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000', $request->withHeaders(['x-goog-api-key' => $apiKey])],
            self::PROVIDER_ANTHROPIC => ['https://api.anthropic.com/v1/models?limit=1000', $request->withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => '2023-06-01'])],
            self::PROVIDER_OPENROUTER => ['https://openrouter.ai/api/v1/models', $request],
            self::PROVIDER_OPENAI => ['https://api.openai.com/v1/models', $request->withToken($apiKey)],
            default => [
                preg_replace('#/chat/completions(\?.*)?$#', '', self::chatEndpoint($baseUrl)).'/models',
                $apiKey === '' ? $request : $request->withToken($apiKey),
            ],
        };

        try {
            $response = $request->get($url);
            if (! $response->successful()) {
                throw self::failure($provider, $response);
            }
        } catch (Throwable $e) {
            throw new RuntimeException(SecretScrubber::clean($e->getMessage(), [$apiKey]), 0, $e);
        }

        return collect((array) ($response->json('data') ?? $response->json('models')))
            ->filter(fn ($m) => is_array($m)
                && in_array('generateContent', $m['supportedGenerationMethods'] ?? ['generateContent'], true)
                && in_array('text', $m['architecture']['output_modalities'] ?? ['text'], true))
            ->sortByDesc(fn (array $m) => (int) ($m['created'] ?? 0))
            ->map(fn (array $m) => (string) preg_replace('#^models/#', '', (string) ($m['id'] ?? $m['name'] ?? '')))
            // Speech and picture models, and OpenRouter's batch-only copies, can't write a theme.
            ->reject(fn (string $id) => $id === '' || preg_match('/embed|tts|whisper|audio|realtime|transcri|image|dall-e|moderation|sora|guard|veo|imagen|:batch$/i', $id) === 1)
            // OpenAI's older completion models and its search models don't take a normal chat.
            ->reject(fn (string $id) => $provider === self::PROVIDER_OPENAI && preg_match('/davinci|babbage|instruct|search|deep-research/i', $id) === 1)
            ->unique()->values()->all();
    }

    /**
     * The model to use when the provider no longer has the saved one: the one its message names (Gemini),
     * or else our default. Custom endpoints have no default that is sure to exist there.
     *
     * @param  array<string, mixed>  $cfg
     */
    private static function replacementModel(array $cfg, string $error): ?string
    {
        if ($cfg['provider'] === self::PROVIDER_OPENAI_COMPATIBLE) {
            return null;
        }

        $model = self::providers()[$cfg['provider']]['default_model'];
        if ($cfg['provider'] === self::PROVIDER_GEMINI && preg_match('/(?:use|try)\s+models\/([a-zA-Z0-9._-]+)/i', $error, $m)) {
            $model = rtrim($m[1], '.');
        }

        return strcasecmp($model, (string) $cfg['model']) === 0 ? null : $model;
    }

    private static function failure(string $provider, Response $response): RuntimeException
    {
        $error = (string) ($response->json('error.message') ?: $response->body());
        $message = self::providers()[$provider]['label'].' error (HTTP '.$response->status().'): '.$error;

        // OpenRouter also answers 404 when the account's own settings rule every provider out, and a
        // custom address answers 404 when it is wrong, so there the message has to say it is the model.
        $modelGone = match ($provider) {
            self::PROVIDER_OPENROUTER => preg_match('/not a valid model|No endpoints found for /i', $error) === 1,
            self::PROVIDER_OPENAI_COMPATIBLE => in_array($response->status(), [400, 404], true)
                && preg_match('/\bmodel\b.*(not found|not exist|decommissioned)/is', $error) === 1,
            default => $response->status() === 404,
        };

        return $modelGone ? new AiModelUnavailableException($message) : new RuntimeException($message);
    }

    /** @param  array<string, mixed>  $cfg */
    private static function callProvider(array $cfg, string $apiKey, string $systemPrompt, string $userPrompt, bool $expectJson): string
    {
        return match ($cfg['provider']) {
            self::PROVIDER_GEMINI => self::callGemini($cfg['model'], $apiKey, $systemPrompt, $userPrompt, $expectJson),
            self::PROVIDER_ANTHROPIC => self::callAnthropic($cfg['model'], $apiKey, $systemPrompt, $userPrompt),
            self::PROVIDER_OPENROUTER => self::callOpenAiCompatible(
                self::PROVIDER_OPENROUTER,
                'https://openrouter.ai/api/v1/chat/completions',
                $cfg['model'],
                $apiKey,
                $systemPrompt,
                $userPrompt,
                ['HTTP-Referer' => url('/'), 'X-Title' => 'Mudah CMS']
            ),
            self::PROVIDER_OPENAI_COMPATIBLE => self::callOpenAiCompatible(
                self::PROVIDER_OPENAI_COMPATIBLE,
                self::chatEndpoint($cfg['base_url']),
                $cfg['model'],
                $apiKey,
                $systemPrompt,
                $userPrompt
            ),
            default => self::callOpenAiCompatible(
                self::PROVIDER_OPENAI,
                'https://api.openai.com/v1/chat/completions',
                $cfg['model'],
                $apiKey,
                $systemPrompt,
                $userPrompt
            ),
        };
    }

    private static function callGemini(
        string $model,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        bool $expectJson = true
    ): string {
        $cleanModel = ltrim((string) preg_replace('#^models/#i', '', trim($model)), '/');
        if ($cleanModel === '') {
            $cleanModel = self::providers()[self::PROVIDER_GEMINI]['default_model'];
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.urlencode($cleanModel).':generateContent';

        $generationConfig = ['temperature' => 0.4];
        if ($expectJson) {
            $generationConfig['responseMimeType'] = 'application/json';
        }

        // Key goes in a header, never in the URL (URLs end up in error messages and server logs).
        $response = Http::timeout(self::$timeout)->acceptJson()->withHeaders(['x-goog-api-key' => $apiKey])->post($url, [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => $generationConfig,
        ]);

        if (! $response->successful()) {
            throw self::failure(self::PROVIDER_GEMINI, $response);
        }

        $text = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
        if ($text === '') {
            throw new RuntimeException('Gemini returned an empty response.');
        }

        return $text;
    }

    private static function callAnthropic(string $model, string $apiKey, string $systemPrompt, string $userPrompt): string
    {
        $response = Http::timeout(self::$timeout)
            ->acceptJson()
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                // The model's thinking counts towards this limit too.
                'max_tokens' => 16000,
                'system' => $systemPrompt,
                'messages' => [
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);

        if (! $response->successful()) {
            throw self::failure(self::PROVIDER_ANTHROPIC, $response);
        }

        // Newer models put a "thinking" block before the answer, so pick out the text blocks.
        $text = collect((array) $response->json('content'))->where('type', 'text')->pluck('text')->implode('');
        $stopReason = $response->json('stop_reason');
        if ($stopReason === 'max_tokens') {
            throw new RuntimeException('The AI ran out of room before it finished. Ask for something shorter or simpler.');
        }
        if ($stopReason === 'refusal') {
            throw new RuntimeException('Claude declined this request. Try describing it differently.');
        }
        if ($text === '') {
            throw new RuntimeException('Anthropic returned an empty response.');
        }

        return $text;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    private static function callOpenAiCompatible(
        string $provider,
        string $endpoint,
        string $model,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        array $extraHeaders = []
    ): string {
        $req = Http::timeout(self::$timeout)->acceptJson()->withHeaders($extraHeaders);
        if ($apiKey !== '') {
            $req = $req->withToken($apiKey);
        }

        $response = $req->post($endpoint, [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ]);

        if (! $response->successful()) {
            throw self::failure($provider, $response);
        }

        $text = (string) ($response->json('choices.0.message.content') ?? '');
        if ($text === '') {
            throw new RuntimeException('AI Provider returned an empty response.');
        }

        return $text;
    }
}
