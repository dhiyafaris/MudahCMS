<?php

namespace App\Support\Ai;

use App\Support\Cms;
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
                'default_model' => 'gemini-2.5-flash',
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

        Cms::setSetting('ai_provider', $provider, 'ai');
        Cms::setSetting('ai_model', trim($model) ?: $providers[$provider]['default_model'], 'ai');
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
    public static function complete(string $systemPrompt, string $userPrompt): string
    {
        $cfg = self::configSummary();
        $apiKey = self::decryptedApiKey();

        if ($apiKey === '' && $cfg['provider'] !== self::PROVIDER_OPENAI_COMPATIBLE) {
            throw new RuntimeException('No AI API key configured. Please save your provider API key first.');
        }

        return match ($cfg['provider']) {
            self::PROVIDER_GEMINI => self::callGemini($cfg['model'], $apiKey, $systemPrompt, $userPrompt),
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

    private static function callGemini(string $model, string $apiKey, string $systemPrompt, string $userPrompt): string
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.urlencode($model).':generateContent?key='.urlencode($apiKey);

        $response = Http::timeout(90)->acceptJson()->post($url, [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'responseMimeType' => 'application/json',
            ],
        ]);

        if (! $response->successful()) {
            $err = $response->json('error.message') ?: $response->body();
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
