<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FetchAiModelsRequest;
use App\Http\Requests\TestAiCredentialsRequest;
use App\Http\Requests\UpdateAiCredentialsRequest;
use App\Models\User;
use App\Models\UserAiCredential;
use App\Services\AiErrorMessage;
use App\Services\AiProviderCatalog;
use App\Services\AiProviderFactory;
use App\Services\ExternalUrlValidator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiCredentialsController extends Controller
{
    use AuthorizesRequests;

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->buildPayload($request->user()));
    }

    public function update(UpdateAiCredentialsRequest $request): JsonResponse
    {
        $user = $request->user();
        $existing = $user->aiCredential()->first();

        if ($existing) {
            $this->authorize('update', $existing);
        }

        $preset = (string) $request->input('preset');
        $protocol = (string) $request->input('protocol');
        $presetDef = AiProviderCatalog::findPreset($preset);

        $baseUrl = trim((string) $request->input('base_url', ''));
        if ($protocol === 'gemini') {
            $baseUrl = '';
        } elseif ($baseUrl === '' && ! empty($presetDef['base_url'])) {
            $baseUrl = (string) $presetDef['base_url'];
        }

        $model = trim((string) $request->input('model', ''));
        $attributes = [
            'is_active' => $request->boolean('is_active'),
            'preset' => $preset,
            'protocol' => $protocol,
            'base_url' => $baseUrl !== '' ? rtrim($baseUrl, '/') : null,
            'model' => $model !== '' ? $model : null,
        ];

        $incomingKey = trim((string) $request->input('api_key', ''));
        if ($incomingKey !== '') {
            $attributes['api_key_encrypted'] = $incomingKey;
            $attributes['key_hint'] = UserAiCredential::maskKey($incomingKey);
            $attributes['last_verified_at'] = null;
        }

        UserAiCredential::updateOrCreate(
            ['user_id' => $user->id],
            $attributes
        );
        $user->unsetRelation('aiCredential');

        return response()->json(array_merge(
            ['message' => 'Credenciais de IA salvas com segurança.'],
            $this->buildPayload($user)
        ));
    }

    public function test(TestAiCredentialsRequest $request): JsonResponse
    {
        $user = $request->user();
        $existing = $user->aiCredential()->first();

        if ($existing) {
            $this->authorize('view', $existing);
        }

        $preset = (string) $request->input('preset');
        $protocol = (string) $request->input('protocol');
        $presetDef = AiProviderCatalog::findPreset($preset);
        $model = trim((string) $request->input('model'));

        $baseUrl = trim((string) $request->input('base_url', ''));
        if ($protocol !== 'gemini' && $baseUrl === '' && ! empty($presetDef['base_url'])) {
            $baseUrl = (string) $presetDef['base_url'];
        }
        $baseUrl = rtrim($baseUrl, '/');

        if ($protocol !== 'gemini') {
            $check = ExternalUrlValidator::validate($baseUrl);
            if (! $check['valid']) {
                return response()->json([
                    'ok' => false,
                    'message' => $check['error'] ?? 'URL base inválida.',
                ], 422);
            }
        }

        $incomingKey = trim((string) $request->input('api_key', ''));
        $apiKey = $incomingKey !== ''
            ? $incomingKey
            : trim((string) ($existing?->api_key_encrypted ?? ''));

        if ($apiKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Nenhuma chave de API disponível para teste.',
            ], 422);
        }

        try {
            $response = match ($protocol) {
                'anthropic' => $this->probeAnthropic($baseUrl, $apiKey, $model),
                'gemini' => $this->probeGemini($apiKey, $model),
                default => $this->probeOpenAiCompatible($baseUrl, $apiKey, $model, $preset),
            };
        } catch (Throwable $e) {
            Log::warning('Falha ao testar credenciais de IA', [
                'user_id' => $user->id,
                'protocol' => $protocol,
                'error' => $this->scrubSecret($e->getMessage(), $apiKey),
            ]);

            return response()->json([
                'ok' => false,
                'message' => AiErrorMessage::fromThrowable($e),
            ], 422);
        }

        if (! $response->successful()) {
            Log::warning('Provedor de IA rejeitou teste de conexão', [
                'user_id' => $user->id,
                'protocol' => $protocol,
                'status' => $response->status(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => AiErrorMessage::fromStatus($response->status()),
            ], 422);
        }

        if ($existing && $incomingKey === '') {
            $existing->forceFill(['last_verified_at' => now()])->save();
        }

        return response()->json([
            'ok' => true,
            'message' => 'Conexão verificada com sucesso.',
            'ai_runtime' => AiProviderFactory::activeSummaryForUser($user),
        ]);
    }

    public function models(FetchAiModelsRequest $request): JsonResponse
    {
        $user = $request->user();
        $existing = $user->aiCredential()->first();

        if ($existing) {
            $this->authorize('view', $existing);
        }

        $preset = (string) $request->input('preset');
        $protocol = (string) $request->input('protocol');
        $presetDef = AiProviderCatalog::findPreset($preset);

        $baseUrl = trim((string) $request->input('base_url', ''));
        if ($protocol !== 'gemini' && $baseUrl === '' && ! empty($presetDef['base_url'])) {
            $baseUrl = (string) $presetDef['base_url'];
        }
        $baseUrl = rtrim($baseUrl, '/');

        if ($protocol !== 'gemini') {
            $check = ExternalUrlValidator::validate($baseUrl);
            if (! $check['valid']) {
                return response()->json([
                    'message' => $check['error'] ?? 'URL base inválida.',
                ], 422);
            }
        }

        $incomingKey = trim((string) $request->input('api_key', ''));
        $apiKey = $incomingKey !== ''
            ? $incomingKey
            : trim((string) ($existing?->api_key_encrypted ?? ''));

        $isPublicOpenRouter = $preset === 'openrouter' && $protocol === 'openai_compatible';
        if ($apiKey === '' && ! $isPublicOpenRouter) {
            return response()->json([
                'message' => 'Nenhuma chave de API disponível para buscar os modelos.',
            ], 422);
        }

        try {
            $response = match ($protocol) {
                'anthropic' => $this->queryAnthropicModels($baseUrl, $apiKey),
                'gemini' => $this->queryGeminiModels($apiKey),
                default => $this->queryOpenAiCompatibleModels($baseUrl, $apiKey, $preset),
            };
        } catch (Throwable $e) {
            Log::warning('Falha ao listar modelos do provedor de IA', [
                'user_id' => $user->id,
                'protocol' => $protocol,
                'error' => $this->scrubSecret($e->getMessage(), $apiKey),
            ]);

            return response()->json([
                'message' => AiErrorMessage::fromThrowable($e),
            ], 422);
        }

        if (! $response->successful()) {
            Log::warning('Provedor de IA rejeitou listagem de modelos', [
                'user_id' => $user->id,
                'protocol' => $protocol,
                'status' => $response->status(),
            ]);

            return response()->json([
                'message' => AiErrorMessage::fromStatus($response->status()),
            ], 422);
        }

        $models = match ($protocol) {
            'anthropic' => $this->parseAnthropicModels($response->json()),
            'gemini' => $this->parseGeminiModels($response->json()),
            default => $this->parseOpenAiCompatibleModels($response->json()),
        };

        return response()->json([
            'models' => $models,
            'total' => count($models),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        $existing = $user->aiCredential()->first();

        if ($existing) {
            $this->authorize('delete', $existing);
            $existing->delete();
        }
        $user->unsetRelation('aiCredential');

        return response()->json(array_merge(
            ['message' => 'Credenciais pessoais removidas. O Modo Vibe voltou ao padrão do sistema.'],
            $this->buildPayload($user)
        ));
    }

    protected function openAiCompatibleHeaders(string $baseUrl, string $preset): array
    {
        if ($preset === 'openrouter' || str_contains(strtolower($baseUrl), 'openrouter.ai')) {
            return [
                'HTTP-Referer' => (string) config('app.url', 'https://contanamassa.org'),
                'X-Title' => (string) config('app.name', 'Conta na Massa'),
            ];
        }

        return [];
    }

    protected function probeOpenAiCompatible(string $baseUrl, string $apiKey, string $model, string $preset)
    {
        $headers = $this->openAiCompatibleHeaders($baseUrl, $preset);

        $endpoint = str_ends_with($baseUrl, '/chat/completions')
            ? $baseUrl
            : $baseUrl.'/chat/completions';

        return Http::withToken($apiKey)
            ->withHeaders($headers)
            ->acceptJson()
            ->timeout(15)
            ->post($endpoint, [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => 'ping'],
                ],
                'max_tokens' => 5,
            ]);
    }

    protected function probeAnthropic(string $baseUrl, string $apiKey, string $model)
    {
        $endpoint = str_ends_with($baseUrl, '/messages')
            ? $baseUrl
            : $baseUrl.'/messages';

        return Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()
            ->timeout(15)
            ->post($endpoint, [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => 'ping'],
                ],
                'max_tokens' => 5,
            ]);
    }

    protected function probeGemini(string $apiKey, string $model)
    {
        $cleanModel = str_starts_with($model, 'models/') ? substr($model, 7) : $model;
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($cleanModel);

        return Http::withHeaders([
            'x-goog-api-key' => $apiKey,
        ])->acceptJson()
            ->timeout(15)
            ->get($endpoint);
    }

    protected function queryOpenAiCompatibleModels(string $baseUrl, string $apiKey, string $preset)
    {
        $headers = $this->openAiCompatibleHeaders($baseUrl, $preset);
        $normalized = preg_replace('#/chat/completions$#', '', $baseUrl) ?? $baseUrl;
        $endpoint = str_ends_with($normalized, '/models')
            ? $normalized
            : rtrim($normalized, '/').'/models';

        $pending = Http::withHeaders($headers)
            ->acceptJson()
            ->timeout(15);

        if ($apiKey !== '') {
            $pending = $pending->withToken($apiKey);
        }

        return $pending->get($endpoint);
    }

    protected function queryAnthropicModels(string $baseUrl, string $apiKey)
    {
        $normalized = preg_replace('#/messages$#', '', $baseUrl) ?? $baseUrl;
        $endpoint = str_ends_with($normalized, '/models')
            ? $normalized
            : rtrim($normalized, '/').'/models';

        return Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()
            ->timeout(15)
            ->get($endpoint, ['limit' => 100]);
    }

    protected function queryGeminiModels(string $apiKey)
    {
        return Http::withHeaders([
            'x-goog-api-key' => $apiKey,
        ])->acceptJson()
            ->timeout(15)
            ->get('https://generativelanguage.googleapis.com/v1beta/models', ['pageSize' => 100]);
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    protected function parseOpenAiCompatibleModels(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $items = isset($payload['data']) && is_array($payload['data'])
            ? $payload['data']
            : (array_is_list($payload) ? $payload : []);

        return $this->normalizeModelEntries(array_map(function ($item) {
            if (! is_array($item) || empty($item['id'])) {
                return null;
            }

            $id = trim((string) $item['id']);
            $label = trim((string) ($item['name'] ?? $id));

            return ['id' => $id, 'label' => $label !== '' ? $label : $id];
        }, $items));
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    protected function parseAnthropicModels(mixed $payload): array
    {
        if (! is_array($payload) || empty($payload['data']) || ! is_array($payload['data'])) {
            return [];
        }

        return $this->normalizeModelEntries(array_map(function ($item) {
            if (! is_array($item) || empty($item['id'])) {
                return null;
            }

            $id = trim((string) $item['id']);
            $label = trim((string) ($item['display_name'] ?? $id));

            return ['id' => $id, 'label' => $label !== '' ? $label : $id];
        }, $payload['data']));
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    protected function parseGeminiModels(mixed $payload): array
    {
        if (! is_array($payload) || empty($payload['models']) || ! is_array($payload['models'])) {
            return [];
        }

        return $this->normalizeModelEntries(array_map(function ($item) {
            if (! is_array($item) || empty($item['name'])) {
                return null;
            }

            $methods = $item['supportedGenerationMethods'] ?? null;
            if (is_array($methods) && ! in_array('generateContent', $methods, true)) {
                return null;
            }

            $rawName = trim((string) $item['name']);
            $id = str_starts_with($rawName, 'models/') ? substr($rawName, 7) : $rawName;
            $label = trim((string) ($item['displayName'] ?? $id));

            return ['id' => $id, 'label' => $label !== '' ? $label : $id];
        }, $payload['models']));
    }

    /**
     * @param  array<int, array{id: string, label: string}|null>  $entries
     * @return array<int, array{id: string, label: string}>
     */
    protected function normalizeModelEntries(array $entries): array
    {
        $unique = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || $entry['id'] === '') {
                continue;
            }
            $unique[$entry['id']] ??= $entry;
        }

        ksort($unique, SORT_NATURAL | SORT_FLAG_CASE);

        return array_slice(array_values($unique), 0, 500);
    }

    protected function scrubSecret(string $text, string $secret): string
    {
        if ($secret === '') {
            return $text;
        }

        return str_replace($secret, '[REDACTED]', $text);
    }

    protected function buildPayload(User $user): array
    {
        $cred = $user->aiCredential()->first();
        $systemDefault = AiProviderCatalog::systemDefault();

        return [
            'credential' => [
                'is_active' => (bool) ($cred?->is_active ?? false),
                'preset' => $cred?->preset ?? $systemDefault['provider'],
                'protocol' => $cred?->protocol ?? 'openai_compatible',
                'base_url' => $cred?->base_url,
                'model' => $cred?->model ?? '',
                'has_api_key' => $cred?->hasApiKey() ?? false,
                'key_hint' => $cred?->key_hint,
                'last_verified_at' => $cred?->last_verified_at?->toIso8601String(),
            ],
            'presets' => AiProviderCatalog::presets(),
            'protocols' => AiProviderCatalog::protocols(),
            'system_default' => $systemDefault,
            'ai_runtime' => AiProviderFactory::activeSummaryForUser($user),
            'security' => [
                'cipher' => (string) config('app.cipher', 'AES-256-CBC'),
                'key_returned_to_client' => false,
                'https_only' => ! (bool) config('services.ai.allow_local_endpoints', false),
                'ssrf_protection' => true,
                'isolated_per_user' => true,
            ],
        ];
    }
}
