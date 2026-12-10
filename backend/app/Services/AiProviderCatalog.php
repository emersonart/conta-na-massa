<?php

namespace App\Services;

class AiProviderCatalog
{
    public const PROTOCOLS = [
        'openai_compatible' => [
            'id' => 'openai_compatible',
            'label' => 'Compatível com OpenAI',
            'requires_base_url' => true,
        ],
        'anthropic' => [
            'id' => 'anthropic',
            'label' => 'Anthropic (Messages API)',
            'requires_base_url' => true,
        ],
        'gemini' => [
            'id' => 'gemini',
            'label' => 'Google Gemini',
            'requires_base_url' => false,
        ],
    ];

    public static function presets(): array
    {
        return [
            [
                'id' => 'openrouter',
                'name' => 'OpenRouter',
                'description' => 'Acesso unificado a dezenas de modelos (GPT, Claude, Llama, Gemini) com uma única chave.',
                'protocol' => 'openai_compatible',
                'base_url' => 'https://openrouter.ai/api/v1',
                'default_model' => 'openai/gpt-4o-mini',
                'docs_url' => 'https://openrouter.ai/keys',
            ],
            [
                'id' => 'openai',
                'name' => 'OpenAI',
                'description' => 'API oficial da OpenAI (GPT-4o mini, GPT-4o, GPT-4.1).',
                'protocol' => 'openai_compatible',
                'base_url' => 'https://api.openai.com/v1',
                'default_model' => 'gpt-4o-mini',
                'docs_url' => 'https://platform.openai.com/api-keys',
            ],
            [
                'id' => 'anthropic',
                'name' => 'Anthropic (Claude)',
                'description' => 'API oficial da Anthropic para modelos Claude.',
                'protocol' => 'anthropic',
                'base_url' => 'https://api.anthropic.com/v1',
                'default_model' => 'claude-3-5-haiku-20241022',
                'docs_url' => 'https://console.anthropic.com/settings/keys',
            ],
            [
                'id' => 'gemini',
                'name' => 'Google Gemini',
                'description' => 'API nativa do Google AI Studio para modelos Gemini.',
                'protocol' => 'gemini',
                'base_url' => null,
                'default_model' => 'gemini-2.0-flash',
                'docs_url' => 'https://aistudio.google.com/apikey',
            ],
            [
                'id' => 'groq',
                'name' => 'Groq',
                'description' => 'Inferência rápida compatível com OpenAI para modelos Llama e Mixtral.',
                'protocol' => 'openai_compatible',
                'base_url' => 'https://api.groq.com/openai/v1',
                'default_model' => 'llama-3.3-70b-versatile',
                'docs_url' => 'https://console.groq.com/keys',
            ],
            [
                'id' => 'deepseek',
                'name' => 'DeepSeek',
                'description' => 'API oficial da DeepSeek compatível com o padrão OpenAI.',
                'protocol' => 'openai_compatible',
                'base_url' => 'https://api.deepseek.com/v1',
                'default_model' => 'deepseek-chat',
                'docs_url' => 'https://platform.deepseek.com/api_keys',
            ],
            [
                'id' => 'together',
                'name' => 'Together AI',
                'description' => 'Hospedagem de modelos abertos compatível com OpenAI.',
                'protocol' => 'openai_compatible',
                'base_url' => 'https://api.together.xyz/v1',
                'default_model' => 'meta-llama/Llama-3.3-70B-Instruct-Turbo',
                'docs_url' => 'https://api.together.xyz/settings/api-keys',
            ],
            [
                'id' => 'custom',
                'name' => 'Manual / Personalizado',
                'description' => 'Configure manualmente endpoint, protocolo e nome do modelo.',
                'protocol' => 'openai_compatible',
                'base_url' => null,
                'default_model' => '',
                'docs_url' => null,
            ],
        ];
    }

    public static function protocols(): array
    {
        return array_values(self::PROTOCOLS);
    }

    public static function findPreset(string $id): ?array
    {
        foreach (self::presets() as $preset) {
            if ($preset['id'] === $id) {
                return $preset;
            }
        }

        return null;
    }

    public static function presetIds(): array
    {
        return array_column(self::presets(), 'id');
    }

    public static function protocolIds(): array
    {
        return array_keys(self::PROTOCOLS);
    }

    public static function systemDefault(): array
    {
        $provider = strtolower(trim((string) config('services.ai.provider', 'openai')));

        $model = match ($provider) {
            'anthropic', 'claude' => (string) config('services.ai.anthropic.model', 'claude-3-5-haiku-20241022'),
            'gemini', 'google' => (string) config('services.ai.gemini.model', 'gemini-2.0-flash'),
            'openrouter' => (string) config('services.ai.openrouter.model', 'openai/gpt-4o-mini'),
            default => (string) config('services.ai.openai.model', 'gpt-4o-mini'),
        };

        $normalizedProvider = match ($provider) {
            'claude' => 'anthropic',
            'google' => 'gemini',
            'openrouter', 'anthropic', 'gemini', 'openai' => $provider,
            default => 'openai',
        };

        return [
            'provider' => $normalizedProvider,
            'model' => $model,
        ];
    }
}
