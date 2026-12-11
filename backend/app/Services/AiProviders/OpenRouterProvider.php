<?php

namespace App\Services\AiProviders;

class OpenRouterProvider extends OpenAiProvider
{
    public function __construct(?string $apiKey = null, ?string $baseUrl = null, ?string $model = null)
    {
        $key = $apiKey ?? (string) config('services.ai.openrouter.key', '');
        $url = $baseUrl ?? (string) (config('services.ai.openrouter.base_url') ?: 'https://openrouter.ai/api/v1');
        $mdl = $model ?? (string) (config('services.ai.openrouter.model') ?: 'openai/gpt-4o-mini');

        parent::__construct($key, $url, $mdl);
    }

    public function getName(): string
    {
        return 'openrouter';
    }
}
