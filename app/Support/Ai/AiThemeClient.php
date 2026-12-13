<?php

namespace App\Support\Ai;

use App\Support\Cms;
use App\Support\Security\SecretScrubber;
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
                'default_model' => 'gpt-4o-mini',
                'endpoint' => 'https://api.openai.com/v1/chat/completions',
            ],
            self::PROVIDER_ANTHROPIC => [
                'label' => 'Anthropic Claude',
                'default_model' => 'claude-sonnet-4-20250514',
                'endpoint' => 'https://api.anthropic.com/v1/messages',
            ],
            self::PROVIDER_OPENROUTER => [
                'label' => 'OpenRouter (Multi-Model)',
                'default_model' => 'google/gemini-2.5-flash',
                'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
            ],
            self::PROVIDER_OPENAI_COMPATIBLE => [
                'label' => 'Custom OpenAI-Compatible (Groq / DeepSeek / Ollama)',
                'default_model' => 'llama-3.3-70b-versatile',
                'endpoint' => '',
            ],
        ];
    }

    public static function saveConfig(string $provider, string $model, ?string $apiKey, ?string $baseUrl = null, bool $clearKey = false): void
    {
        $providers = self::providers();
        if (! array_key_exists($provider, $providers)) {
            $provider = self::PROVIDER_GEMINI;
        }

        $cleanModel = trim($model);
        if ($provider === self::PROVIDER_GEMINI) {
            $cleanModel = ltrim((string) preg_replace('#^models/#i', '', $cleanModel), '/');
        }

        Cms::setSetting('ai_provider', $provider, 'ai');
        Cms::setSetting('ai_model', $cleanModel !== '' ? $cleanModel : $providers[$provider]['default_model'], 'ai');
        Cms::setSetting('ai_base_url', trim((string) ($baseUrl ?? '')), 'ai');

        if ($clearKey) {
            Cms::setSetting('ai_api_key_enc', '', 'ai');
        } elseif ($apiKey !== null && trim($apiKey) !== '') {
            Cms::setSetting('ai_api_key_enc', Crypt::encryptString(trim($apiKey)), 'ai');
        }

        Cms::flushMemoryCache();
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
    public static function complete(string $systemPrompt, string $userPrompt, bool $expectJson = true): string
    {
        $cfg = self::configSummary();
        $apiKey = self::decryptedApiKey();

        if ($apiKey === '' && $cfg['provider'] !== self::PROVIDER_OPENAI_COMPATIBLE) {
            throw new RuntimeException('No AI API key configured. Please save your provider API key first.');
        }

        try {
            return self::callProvider($cfg, $apiKey, $systemPrompt, $userPrompt, $expectJson);
        } catch (Throwable $e) {
            // Errors are shown in the admin and may be logged: never let the key or full URL through.
            throw new RuntimeException(SecretScrubber::clean($e->getMessage(), [$apiKey]), 0, $e);
        }
    }

    /** @param  array<string, mixed>  $cfg */
    private static function callProvider(array $cfg, string $apiKey, string $systemPrompt, string $userPrompt, bool $expectJson): string
    {
        return match ($cfg['provider']) {
            self::PROVIDER_GEMINI => self::callGemini($cfg['model'], $apiKey, $systemPrompt, $userPrompt, $expectJson),
            self::PROVIDER_ANTHROPIC => self::callAnthropic($cfg['model'], $apiKey, $systemPrompt, $userPrompt),
            self::PROVIDER_OPENROUTER => self::callOpenAiCompatible(
                'https://openrouter.ai/api/v1/chat/completions',
                $cfg['model'],
                $apiKey,
                $systemPrompt,
                $userPrompt,
                ['HTTP-Referer' => url('/'), 'X-Title' => 'Mudah CMS']
            ),
            self::PROVIDER_OPENAI_COMPATIBLE => self::callOpenAiCompatible(
                $cfg['base_url'] ?: 'http://localhost:11434/v1/chat/completions',
                $cfg['model'],
                $apiKey,
                $systemPrompt,
                $userPrompt
            ),
            default => self::callOpenAiCompatible(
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
        bool $expectJson = true,
        bool $allowFallback = true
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
        $response = Http::timeout(90)->acceptJson()->withHeaders(['x-goog-api-key' => $apiKey])->post($url, [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => $generationConfig,
        ]);

        if (! $response->successful()) {
            $err = (string) ($response->json('error.message') ?: $response->body());

            // Auto-recover when Google retires an older Gemini model (HTTP 404) by switching to the recommended model
            if ($allowFallback && $response->status() === 404) {
                $fallbackModel = self::providers()[self::PROVIDER_GEMINI]['default_model'];
                if (preg_match('/(?:use|try)\s+models\/([a-zA-Z0-9._-]+)/i', $err, $m)) {
                    $fallbackModel = trim($m[1]);
                }

                if ($fallbackModel !== '' && strcasecmp($fallbackModel, $cleanModel) !== 0) {
                    $retryResult = self::callGemini($fallbackModel, $apiKey, $systemPrompt, $userPrompt, $expectJson, false);
                    Cms::setSetting('ai_model', $fallbackModel, 'ai');
                    Cms::flushMemoryCache();

                    return $retryResult;
                }
            }

            throw new RuntimeException('Gemini API error (HTTP '.$response->status().'): '.$err);
        }

        $text = (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
        if ($text === '') {
            throw new RuntimeException('Gemini returned an empty response.');
        }

        return $text;
    }

    private static function callAnthropic(string $model, string $apiKey, string $systemPrompt, string $userPrompt): string
    {
        $response = Http::timeout(90)
            ->acceptJson()
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => 8192,
                'system' => $systemPrompt,
                'messages' => [
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);

        if (! $response->successful()) {
            $err = $response->json('error.message') ?: $response->body();
            throw new RuntimeException('Anthropic API error (HTTP '.$response->status().'): '.$err);
        }

        $text = (string) ($response->json('content.0.text') ?? '');
        if ($text === '') {
            throw new RuntimeException('Anthropic returned an empty response.');
        }

        return $text;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    private static function callOpenAiCompatible(
        string $endpoint,
        string $model,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        array $extraHeaders = []
    ): string {
        $req = Http::timeout(90)->acceptJson()->withHeaders($extraHeaders);
        if ($apiKey !== '') {
            $req = $req->withToken($apiKey);
        }

        $response = $req->post($endpoint, [
            'model' => $model,
            'temperature' => 0.4,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ]);

        if (! $response->successful()) {
            $err = $response->json('error.message') ?: $response->body();
            throw new RuntimeException('AI Provider error (HTTP '.$response->status().'): '.$err);
        }

        $text = (string) ($response->json('choices.0.message.content') ?? '');
        if ($text === '') {
            throw new RuntimeException('AI Provider returned an empty response.');
        }

        return $text;
    }
}
