<?php

namespace App\Services;

use App\Models\User;
use App\Services\AiProviders\AiProviderInterface;
use App\Services\AiProviders\AnthropicProvider;
use App\Services\AiProviders\GeminiProvider;
use App\Services\AiProviders\OpenAiProvider;
use App\Services\AiProviders\OpenRouterProvider;
use RuntimeException;

class AiProviderFactory
{
    public static function make(?string $overrideProvider = null): AiProviderInterface
    {
        $providerName = strtolower(trim($overrideProvider ?? (string) config('services.ai.provider', 'openai')));

        return match ($providerName) {
            'openai' => new OpenAiProvider,
            'anthropic', 'claude' => new AnthropicProvider,
            'gemini', 'google' => new GeminiProvider,
            'openrouter' => new OpenRouterProvider,
            default => new OpenAiProvider,
        };
    }

    public static function forUser(User $user): AiProviderInterface
    {
        $credential = $user->aiCredential()->first();

        if (! $credential || ! $credential->is_active || ! $credential->hasApiKey()) {
            return self::make();
        }

        $apiKey = trim((string) $credential->api_key_encrypted);
        if ($apiKey === '') {
            return self::make();
        }

        $protocol = $credential->protocol ?: 'openai_compatible';
        $preset = $credential->preset ?: 'custom';
        $presetDef = AiProviderCatalog::findPreset($preset);

        $model = trim((string) ($credential->model ?: ($presetDef['default_model'] ?? '')));
        $baseUrl = trim((string) ($credential->base_url ?: ($presetDef['base_url'] ?? '')));

        if ($protocol !== 'gemini' && $baseUrl !== '') {
            $check = ExternalUrlValidator::validate($baseUrl);
            if (! $check['valid']) {
                throw new RuntimeException($check['error'] ?? 'URL base da credencial de IA inválida.');
            }
        }

        if ($protocol === 'anthropic') {
            return new AnthropicProvider(
                apiKey: $apiKey,
                model: $model !== '' ? $model : null,
                baseUrl: $baseUrl !== '' ? $baseUrl : null
            );
        }

        if ($protocol === 'gemini') {
            return new GeminiProvider(
                apiKey: $apiKey,
                model: $model !== '' ? $model : null
            );
        }

        $extraHeaders = [];
        if ($preset === 'openrouter' || str_contains(strtolower($baseUrl), 'openrouter.ai')) {
            $extraHeaders = [
                'HTTP-Referer' => (string) config('app.url', 'https://contanamassa.org'),
                'X-Title' => (string) config('app.name', 'Conta na Massa'),
            ];
        }

        $providerLabel = $preset !== 'custom' ? $preset : 'openai_compatible';

        return new OpenAiProvider(
            apiKey: $apiKey,
            baseUrl: $baseUrl !== '' ? $baseUrl : null,
            model: $model !== '' ? $model : null,
            providerName: $providerLabel,
            extraHeaders: $extraHeaders
        );
    }

    public static function activeSummaryForUser(User $user): array
    {
        $credential = $user->aiCredential()->first();

        if ($credential && $credential->is_active && $credential->hasApiKey()) {
            $preset = $credential->preset ?: 'custom';
            $protocol = $credential->protocol ?: 'openai_compatible';
            $presetDef = AiProviderCatalog::findPreset($preset);
            $model = trim((string) ($credential->model ?: ($presetDef['default_model'] ?? '')));

            return [
                'source' => 'user',
                'provider' => $preset !== 'custom' ? $preset : $protocol,
                'preset' => $preset,
                'protocol' => $protocol,
                'model' => $model,
            ];
        }

        $default = AiProviderCatalog::systemDefault();
        $defaultProtocol = match ($default['provider']) {
            'anthropic' => 'anthropic',
            'gemini' => 'gemini',
            default => 'openai_compatible',
        };

        return [
            'source' => 'system',
            'provider' => $default['provider'],
            'preset' => $default['provider'],
            'protocol' => $defaultProtocol,
            'model' => $default['model'],
        ];
    }
}
