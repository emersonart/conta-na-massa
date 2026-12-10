<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserAiCredential;
use App\Services\AiErrorMessage;
use App\Services\AiProviderFactory;
use App\Services\AiProviders\AnthropicProvider;
use App\Services\AiProviders\GeminiProvider;
use App\Services\AiProviders\OpenAiProvider;
use App\Services\ExternalUrlValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiCredentialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/ai/credentials')->assertStatus(401);
        $this->putJson('/api/v1/ai/credentials', [])->assertStatus(401);
        $this->postJson('/api/v1/ai/credentials/test', [])->assertStatus(401);
        $this->deleteJson('/api/v1/ai/credentials')->assertStatus(401);
    }

    public function test_get_returns_defaults_and_presets_without_exposing_secrets(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/ai/credentials');

        $response->assertStatus(200)
            ->assertJsonPath('credential.is_active', false)
            ->assertJsonPath('credential.has_api_key', false)
            ->assertJsonPath('credential.key_hint', null)
            ->assertJsonPath('ai_runtime.source', 'system')
            ->assertJsonPath('security.key_returned_to_client', false)
            ->assertJsonPath('security.ssrf_protection', true)
            ->assertJsonMissing(['api_key_encrypted']);

        $presetIds = collect($response->json('presets'))->pluck('id')->all();
        $this->assertContains('openrouter', $presetIds);
        $this->assertContains('openai', $presetIds);
        $this->assertContains('anthropic', $presetIds);
        $this->assertContains('gemini', $presetIds);
        $this->assertContains('custom', $presetIds);
    }

    public function test_put_encrypts_api_key_in_database_and_masks_hint(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plainKey = 'sk-or-v1-secret-token-9876543210';

        $response = $this->putJson('/api/v1/ai/credentials', [
            'is_active' => true,
            'preset' => 'openrouter',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'model' => 'anthropic/claude-3.5-haiku',
            'api_key' => $plainKey,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('credential.is_active', true)
            ->assertJsonPath('credential.preset', 'openrouter')
            ->assertJsonPath('credential.protocol', 'openai_compatible')
            ->assertJsonPath('credential.model', 'anthropic/claude-3.5-haiku')
            ->assertJsonPath('credential.has_api_key', true)
            ->assertJsonPath('credential.key_hint', 'sk-••••3210')
            ->assertJsonPath('ai_runtime.source', 'user')
            ->assertJsonPath('ai_runtime.provider', 'openrouter');

        $this->assertStringNotContainsString($plainKey, $response->getContent());

        $rawColumn = DB::table('user_ai_credentials')
            ->where('user_id', $user->id)
            ->value('api_key_encrypted');

        $this->assertNotEmpty($rawColumn);
        $this->assertNotSame($plainKey, $rawColumn);
        $this->assertStringNotContainsString($plainKey, (string) $rawColumn);

        $stored = UserAiCredential::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($plainKey, $stored->api_key_encrypted);
        $this->assertArrayNotHasKey('api_key_encrypted', $stored->toArray());
    }

    public function test_put_preserves_existing_encrypted_key_when_omitted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $plainKey = 'sk-ant-api03-original-key-7788';

        $this->putJson('/api/v1/ai/credentials', [
            'is_active' => true,
            'preset' => 'anthropic',
            'protocol' => 'anthropic',
            'base_url' => 'https://api.anthropic.com/v1',
            'model' => 'claude-3-5-haiku-20241022',
            'api_key' => $plainKey,
        ])->assertStatus(200);

        $updateResponse = $this->putJson('/api/v1/ai/credentials', [
            'is_active' => true,
            'preset' => 'anthropic',
            'protocol' => 'anthropic',
            'base_url' => 'https://api.anthropic.com/v1',
            'model' => 'claude-sonnet-4-20250514',
        ]);

        $updateResponse->assertStatus(200)
            ->assertJsonPath('credential.model', 'claude-sonnet-4-20250514')
            ->assertJsonPath('credential.has_api_key', true)
            ->assertJsonPath('credential.key_hint', 'sk-••••7788');

        $stored = UserAiCredential::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($plainKey, $stored->api_key_encrypted);
    }

    public function test_credentials_are_isolated_between_users(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        UserAiCredential::create([
            'user_id' => $userA->id,
            'is_active' => true,
            'preset' => 'openai',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
            'api_key_encrypted' => 'sk-user-a-secret-1111',
            'key_hint' => 'sk-••••1111',
        ]);

        Sanctum::actingAs($userB);

        $this->getJson('/api/v1/ai/credentials')
            ->assertStatus(200)
            ->assertJsonPath('credential.has_api_key', false)
            ->assertJsonPath('credential.key_hint', null)
            ->assertJsonPath('ai_runtime.source', 'system');

        $this->deleteJson('/api/v1/ai/credentials')->assertStatus(200);

        $this->assertSame('sk-user-a-secret-1111', $userA->fresh('aiCredential')->aiCredential->api_key_encrypted);
    }

    public function test_ssrf_and_unsafe_base_urls_are_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $unsafeUrls = [
            'http://api.openai.com/v1',
            'https://localhost:8080/v1',
            'https://127.0.0.1/v1',
            'https://10.0.0.5/v1',
            'https://192.168.1.10/v1',
            'https://169.254.169.254/latest/meta-data',
            'https://[::1]/v1',
            'https://ollama.local/v1',
            'https://ai.internal/v1',
            'https://user:pass@api.openai.com/v1',
        ];

        foreach ($unsafeUrls as $url) {
            $this->putJson('/api/v1/ai/credentials', [
                'is_active' => true,
                'preset' => 'custom',
                'protocol' => 'openai_compatible',
                'base_url' => $url,
                'model' => 'gpt-4o-mini',
                'api_key' => 'sk-test-12345678',
            ])->assertStatus(422)
                ->assertJsonValidationErrors(['base_url']);
        }

        $dnsPrivateCheck = ExternalUrlValidator::validate(
            'https://internal-proxy.example.com/v1',
            false,
            fn () => ['127.0.0.1']
        );
        $this->assertFalse($dnsPrivateCheck['valid']);
    }

    public function test_delete_removes_user_credentials_and_reverts_to_system_default(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/ai/credentials', [
            'is_active' => true,
            'preset' => 'groq',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://api.groq.com/openai/v1',
            'model' => 'llama-3.3-70b-versatile',
            'api_key' => 'gsk_test_key_12345678',
        ])->assertStatus(200);

        $deleteResponse = $this->deleteJson('/api/v1/ai/credentials');

        $deleteResponse->assertStatus(200)
            ->assertJsonPath('credential.is_active', false)
            ->assertJsonPath('credential.has_api_key', false)
            ->assertJsonPath('ai_runtime.source', 'system');

        $this->assertDatabaseMissing('user_ai_credentials', ['user_id' => $user->id]);
    }

    public function test_provider_factory_resolves_user_credentials_and_system_fallback(): void
    {
        $user = User::factory()->create();

        // System default when no credential exists
        $defaultProvider = AiProviderFactory::forUser($user);
        $this->assertInstanceOf(OpenAiProvider::class, $defaultProvider);

        // OpenAI-compatible (OpenRouter / manual)
        UserAiCredential::create([
            'user_id' => $user->id,
            'is_active' => true,
            'preset' => 'openrouter',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'model' => 'openai/gpt-4o-mini',
            'api_key_encrypted' => 'sk-or-test-12345678',
            'key_hint' => 'sk-••••5678',
        ]);
        $user->refresh();

        $orProvider = AiProviderFactory::forUser($user);
        $this->assertInstanceOf(OpenAiProvider::class, $orProvider);
        $this->assertSame('openrouter', $orProvider->getName());
        $this->assertSame('openai/gpt-4o-mini', $orProvider->getModel());

        // Anthropic with custom base URL
        $user->aiCredential->update([
            'preset' => 'anthropic',
            'protocol' => 'anthropic',
            'base_url' => 'https://custom-anthropic.example.com/v1',
            'model' => 'claude-3-5-haiku-20241022',
            'api_key_encrypted' => 'sk-ant-test-12345678',
        ]);
        $user->refresh();

        $anthropicProvider = AiProviderFactory::forUser($user);
        $this->assertInstanceOf(AnthropicProvider::class, $anthropicProvider);
        $this->assertSame('anthropic', $anthropicProvider->getName());
        $this->assertSame('claude-3-5-haiku-20241022', $anthropicProvider->getModel());

        // Gemini
        $user->aiCredential->update([
            'preset' => 'gemini',
            'protocol' => 'gemini',
            'base_url' => null,
            'model' => 'gemini-2.0-flash',
            'api_key_encrypted' => 'AIzaTestKey12345678',
        ]);
        $user->refresh();

        $geminiProvider = AiProviderFactory::forUser($user);
        $this->assertInstanceOf(GeminiProvider::class, $geminiProvider);
        $this->assertSame('gemini', $geminiProvider->getName());
        $this->assertSame('gemini-2.0-flash', $geminiProvider->getModel());

        // Disabled user credential falls back to system
        $user->aiCredential->update(['is_active' => false]);
        $user->refresh();
        $summary = AiProviderFactory::activeSummaryForUser($user);
        $this->assertSame('system', $summary['source']);
    }

    public function test_connection_endpoint_verifies_providers_and_scrubs_secrets_on_error(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $secretKey = 'sk-secret-do-not-leak-9999';

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response(['id' => 'cmpl-1'], 200),
            'https://api.anthropic.com/v1/messages' => Http::response([
                'error' => ['message' => "Invalid key {$secretKey}"],
            ], 401),
        ]);

        $this->postJson('/api/v1/ai/credentials/test', [
            'preset' => 'openrouter',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
            'model' => 'openai/gpt-4o-mini',
            'api_key' => 'sk-or-valid-key-1234',
        ])->assertStatus(200)
            ->assertJsonPath('ok', true);

        $failResponse = $this->postJson('/api/v1/ai/credentials/test', [
            'preset' => 'anthropic',
            'protocol' => 'anthropic',
            'base_url' => 'https://api.anthropic.com/v1',
            'model' => 'claude-3-5-haiku-20241022',
            'api_key' => $secretKey,
        ]);

        $failResponse->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertStringNotContainsString($secretKey, $failResponse->getContent());
        $this->assertStringNotContainsString('Invalid key', $failResponse->getContent());
        $this->assertSame(AiErrorMessage::fromStatus(401), $failResponse->json('message'));
    }

    public function test_fetch_models_supports_openai_compatible_anthropic_and_gemini(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Http::fake([
            'https://openrouter.ai/api/v1/models' => Http::response([
                'data' => [
                    ['id' => 'openai/gpt-4o-mini', 'name' => 'OpenAI: GPT-4o Mini'],
                    ['id' => 'anthropic/claude-3.5-haiku', 'name' => 'Anthropic: Claude 3.5 Haiku'],
                ],
            ], 200),
            'https://api.anthropic.com/v1/models*' => Http::response([
                'data' => [
                    ['id' => 'claude-3-5-haiku-20241022', 'display_name' => 'Claude 3.5 Haiku'],
                    ['id' => 'claude-sonnet-4-20250514', 'display_name' => 'Claude Sonnet 4'],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/models*' => Http::response([
                'models' => [
                    [
                        'name' => 'models/gemini-2.0-flash',
                        'displayName' => 'Gemini 2.0 Flash',
                        'supportedGenerationMethods' => ['generateContent'],
                    ],
                    [
                        'name' => 'models/text-embedding-004',
                        'displayName' => 'Embedding 004',
                        'supportedGenerationMethods' => ['embedContent'],
                    ],
                ],
            ], 200),
        ]);

        // OpenRouter works even without an API key
        $orResponse = $this->postJson('/api/v1/ai/credentials/models', [
            'preset' => 'openrouter',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://openrouter.ai/api/v1',
        ]);
        $orResponse->assertStatus(200)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('models.0.id', 'anthropic/claude-3.5-haiku')
            ->assertJsonPath('models.1.id', 'openai/gpt-4o-mini');

        // Anthropic
        $anthropicResponse = $this->postJson('/api/v1/ai/credentials/models', [
            'preset' => 'anthropic',
            'protocol' => 'anthropic',
            'base_url' => 'https://api.anthropic.com/v1',
            'api_key' => 'sk-ant-test-12345678',
        ]);
        $anthropicResponse->assertStatus(200)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('models.0.id', 'claude-3-5-haiku-20241022');

        // Gemini filters out non-generateContent models
        $geminiResponse = $this->postJson('/api/v1/ai/credentials/models', [
            'preset' => 'gemini',
            'protocol' => 'gemini',
            'api_key' => 'AIzaTestKey12345678',
        ]);
        $geminiResponse->assertStatus(200)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('models.0.id', 'gemini-2.0-flash');
    }

    public function test_fetch_models_blocks_ssrf_and_scrubs_secret_on_error(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/ai/credentials/models', [
            'preset' => 'custom',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://127.0.0.1/v1',
            'api_key' => 'sk-test-12345678',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['base_url']);

        $secretKey = 'sk-leak-check-9999';
        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'error' => ['message' => "Incorrect API key provided: {$secretKey}"],
            ], 401),
        ]);

        $failResponse = $this->postJson('/api/v1/ai/credentials/models', [
            'preset' => 'openai',
            'protocol' => 'openai_compatible',
            'base_url' => 'https://api.openai.com/v1',
            'api_key' => $secretKey,
        ]);

        $failResponse->assertStatus(422);
        $this->assertStringNotContainsString($secretKey, $failResponse->getContent());
        $this->assertStringNotContainsString('Incorrect API key', $failResponse->getContent());
        $this->assertSame(AiErrorMessage::fromStatus(401), $failResponse->json('message'));
    }

    public function test_ai_error_message_maps_technical_errors_without_leaking_details(): void
    {
        $authMsg = AiErrorMessage::fromThrowable(new \RuntimeException('HTTP 401 unauthorized: invalid_api_key sk-secret'));
        $this->assertStringNotContainsString('sk-secret', $authMsg);
        $this->assertStringContainsString('autenticar', $authMsg);

        $notFoundMsg = AiErrorMessage::fromThrowable(new \RuntimeException('Error 404 model_not_found'));
        $this->assertStringNotContainsString('404', $notFoundMsg);
        $this->assertStringContainsString('não foi encontrado', $notFoundMsg);

        $rateMsg = AiErrorMessage::fromThrowable(new \RuntimeException('HTTP 429 Too Many Requests'));
        $this->assertStringNotContainsString('429', $rateMsg);
        $this->assertStringContainsString('limite de requisições', $rateMsg);

        $unavailableMsg = AiErrorMessage::fromThrowable(new \RuntimeException('Server error (HTTP 503) occurred.'));
        $this->assertStringNotContainsString('503', $unavailableMsg);
        $this->assertStringNotContainsString('Server error', $unavailableMsg);
        $this->assertStringContainsString('indisponível', $unavailableMsg);

        $genericMsg = AiErrorMessage::fromThrowable(new \RuntimeException('SQLSTATE[HY000] stack trace leak'));
        $this->assertStringNotContainsString('SQLSTATE', $genericMsg);
        $this->assertStringContainsString('problema interno', $genericMsg);
    }
}
