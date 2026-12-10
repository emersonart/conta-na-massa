<?php

namespace App\Services\AiProviders;

use App\Services\AiErrorMessage;
use Generator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class AnthropicProvider implements AiProviderInterface
{
    protected string $apiKey;

    protected string $model;

    protected string $baseUrl;

    public function __construct(?string $apiKey = null, ?string $model = null, ?string $baseUrl = null)
    {
        $this->apiKey = $apiKey ?? (string) config('services.ai.anthropic.key', env('ANTHROPIC_API_KEY', ''));
        $this->model = $model ?? (string) config('services.ai.anthropic.model', env('ANTHROPIC_MODEL', 'claude-3-5-haiku-20241022'));
        $baseUrlConfig = $baseUrl ?? (string) config('services.ai.anthropic.base_url', env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'));
        $this->baseUrl = ! empty($baseUrlConfig) ? rtrim($baseUrlConfig, '/') : 'https://api.anthropic.com/v1';
    }

    public function getName(): string
    {
        return 'anthropic';
    }

    public function getModel(): string
    {
        return $this->model;
    }

    protected function messagesEndpoint(): string
    {
        if (str_ends_with($this->baseUrl, '/messages')) {
            return $this->baseUrl;
        }

        return $this->baseUrl.'/messages';
    }

    protected function formatMessages(array $messages): array
    {
        $formatted = [];
        $pendingToolResults = [];

        $flushToolResults = static function () use (&$formatted, &$pendingToolResults): void {
            if (! empty($pendingToolResults)) {
                $formatted[] = [
                    'role' => 'user',
                    'content' => $pendingToolResults,
                ];
                $pendingToolResults = [];
            }
        };

        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';

            if ($role === 'tool') {
                $pendingToolResults[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => $msg['tool_call_id'] ?? '',
                    'content' => (string) ($msg['content'] ?? ''),
                ];

                continue;
            }

            $flushToolResults();

            if ($role === 'assistant' && ! empty($msg['tool_calls'])) {
                $blocks = [];
                if (! empty($msg['content'])) {
                    $blocks[] = [
                        'type' => 'text',
                        'text' => (string) $msg['content'],
                    ];
                }
                foreach ($msg['tool_calls'] as $tc) {
                    $fn = $tc['function'] ?? [];
                    $rawArgs = $fn['arguments'] ?? '{}';
                    $decodedArgs = is_string($rawArgs) ? (json_decode($rawArgs, true) ?: new \stdClass) : $rawArgs;
                    $blocks[] = [
                        'type' => 'tool_use',
                        'id' => $tc['id'] ?? uniqid('toolu_'),
                        'name' => $fn['name'] ?? ($tc['name'] ?? ''),
                        'input' => empty($decodedArgs) ? new \stdClass : $decodedArgs,
                    ];
                }
                $formatted[] = [
                    'role' => 'assistant',
                    'content' => $blocks,
                ];

                continue;
            }

            $formatted[] = [
                'role' => $role === 'assistant' ? 'assistant' : 'user',
                'content' => (string) ($msg['content'] ?? ''),
            ];
        }

        $flushToolResults();

        return $formatted;
    }

    public function generateResponse(string $systemPrompt, array $messages, array $tools = []): array
    {
        if (empty($this->apiKey)) {
            $lastUserMsg = end($messages)['content'] ?? '';

            return [
                'reply' => "💡 [Modo Demonstração] Chave da Anthropic não configurada. Recebi: \"{$lastUserMsg}\". Configure suas credenciais no Modo Vibe ou no `.env`.",
                'tool_calls' => [],
                'usage' => ['prompt_tokens' => 0, 'completion_tokens' => 0],
            ];
        }

        $payload = [
            'model' => $this->model,
            'system' => $systemPrompt,
            'messages' => $this->formatMessages($messages),
            'max_tokens' => 2048,
            'temperature' => 0.4,
        ];

        if (! empty($tools)) {
            $payload['tools'] = array_map(function ($tool) {
                return [
                    'name' => $tool['name'],
                    'description' => $tool['description'] ?? '',
                    'input_schema' => $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass],
                ];
            }, $tools);
        }

        $response = Http::withHeaders([
            'x-api-key' => $this->apiKey,
            'anthropic-version' => '2023-06-01',
            'Content-Type' => 'application/json',
        ])->connectTimeout(15)->timeout(120)->post($this->messagesEndpoint(), $payload);

        if (! $response->successful()) {
            Log::error('Anthropic Provider error', ['status' => $response->status()]);
            throw new RuntimeException(AiErrorMessage::fromStatus($response->status()));
        }

        $contents = $response->json('content', []);
        $reply = '';
        $toolCalls = [];

        foreach ($contents as $block) {
            if (($block['type'] ?? '') === 'text') {
                $reply .= $block['text'] ?? '';
            } elseif (($block['type'] ?? '') === 'tool_use') {
                $toolCalls[] = [
                    'id' => $block['id'] ?? '',
                    'name' => $block['name'] ?? '',
                    'arguments' => $block['input'] ?? [],
                ];
            }
        }

        $rawUsage = $response->json('usage', []);

        return [
            'reply' => $reply,
            'tool_calls' => $toolCalls,
            'usage' => [
                'prompt_tokens' => (int) ($rawUsage['input_tokens'] ?? 0),
                'completion_tokens' => (int) ($rawUsage['output_tokens'] ?? 0),
            ],
        ];
    }

    public function streamResponse(string $systemPrompt, array $messages, array $tools = []): Generator
    {
        if (empty($this->apiKey)) {
            yield ['type' => 'text', 'content' => '💡 [Modo Demonstração] Chave da Anthropic não configurada. Configure suas credenciais no Modo Vibe ou no `.env`.'];

            return;
        }

        try {
            $res = $this->generateResponse($systemPrompt, $messages, $tools);
            if (! empty($res['reply'])) {
                yield ['type' => 'text', 'content' => $res['reply']];
            }
            if (! empty($res['usage'])) {
                yield [
                    'type' => 'usage',
                    'prompt_tokens' => $res['usage']['prompt_tokens'] ?? 0,
                    'completion_tokens' => $res['usage']['completion_tokens'] ?? 0,
                    'total_tokens' => ($res['usage']['prompt_tokens'] ?? 0) + ($res['usage']['completion_tokens'] ?? 0),
                ];
            }
            foreach ($res['tool_calls'] as $tc) {
                yield [
                    'type' => 'tool_call',
                    'id' => $tc['id'] ?? '',
                    'name' => $tc['name'],
                    'arguments' => $tc['arguments'],
                ];
            }
        } catch (Throwable $e) {
            Log::error('Anthropic Provider streamResponse error', ['message' => $e->getMessage()]);
            $message = $e instanceof RuntimeException && ! str_contains(strtolower($e->getMessage()), 'http')
                ? $e->getMessage()
                : AiErrorMessage::fromThrowable($e);
            yield ['type' => 'error', 'message' => $message];
        }
    }
}
