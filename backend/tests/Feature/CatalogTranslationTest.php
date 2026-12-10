<?php

namespace Tests\Feature;

use App\Models\CatalogRecipe;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\AiProviders\AiProviderInterface;
use App\Services\CatalogTranslationService;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogTranslationTest extends TestCase
{
    use RefreshDatabase;

    private function createEnglishCatalogRecipe(): CatalogRecipe
    {
        return CatalogRecipe::create([
            'slug' => 'apple-cake-en',
            'source' => 'themealdb',
            'source_id' => '99999',
            'source_url' => 'https://www.themealdb.com/meal/99999',
            'license' => 'TheMealDB Public API',
            'language' => 'en',
            'content_hash' => hash('sha256', 'apple-cake-en'),
            'title' => 'Apple Cake',
            'description' => 'Classic English dessert.',
            'category' => 'Sobremesas',
            'yield_quantity' => 8,
            'yield_unit' => 'porções',
            'prep_time_minutes' => 45,
            'difficulty' => 'medio',
            'estimated_cost_tier' => 'medio',
            'vibe_tags' => ['themealdb', 'dessert'],
            'ingredients' => [
                ['name' => 'Flour', 'quantity' => 240, 'unit' => 'g', 'display_quantity' => 2, 'display_unit' => 'xicara'],
                ['name' => 'Butter', 'quantity' => 100, 'unit' => 'g', 'display_quantity' => 0.5, 'display_unit' => 'xicara'],
                ['name' => 'Baking Powder', 'quantity' => 12, 'unit' => 'g', 'display_quantity' => 1, 'display_unit' => 'colher_sopa'],
            ],
            'instructions' => 'Mix flour, butter and baking powder. Bake for 35 minutes.',
            'is_active' => true,
            'synced_at' => now(),
        ]);
    }

    public function test_translates_recipe_via_ai_provider_preserving_original_and_caches_result(): void
    {
        $recipe = $this->createEnglishCatalogRecipe();

        $fakeProvider = new class implements AiProviderInterface {
            public int $calls = 0;

            public function getName(): string
            {
                return 'fake-ai';
            }

            public function getModel(): string
            {
                return 'fake-model';
            }

            public function generateResponse(string $systemPrompt, array $messages, array $tools = []): array
            {
                $this->calls++;

                return [
                    'reply' => json_encode([
                        'title' => 'Bolo de Maçã',
                        'description' => 'Sobremesa inglesa clássica.',
                        'instructions' => 'Misture a farinha de trigo, a manteiga e o fermento em pó. Asse por 35 minutos.',
                        'vibe_tags' => ['themealdb', 'sobremesa'],
                        'ingredients' => [
                            ['original_name' => 'Flour', 'name' => 'Farinha de trigo'],
                            ['original_name' => 'Butter', 'name' => 'Manteiga'],
                            ['original_name' => 'Baking Powder', 'name' => 'Fermento em pó'],
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                    'tool_calls' => [],
                    'usage' => [],
                ];
            }

            public function streamResponse(string $systemPrompt, array $messages, array $tools = []): Generator
            {
                yield ['type' => 'text', 'content' => ''];
            }
        };

        $this->app->instance(AiProviderInterface::class, $fakeProvider);

        /** @var CatalogTranslationService $service */
        $service = $this->app->make(CatalogTranslationService::class);

        $first = $service->translate($recipe, 'pt-BR');
        $this->assertEquals('translated', $first['status']);
        $this->assertEquals('ai', $first['translator']);
        $this->assertEquals(1, $fakeProvider->calls);

        $fresh = $recipe->fresh();
        // Original fields remain untouched
        $this->assertEquals('en', $fresh->language);
        $this->assertEquals('Apple Cake', $fresh->title);
        $this->assertEquals('Flour', $fresh->ingredients[0]['name']);

        // Translation saved under translations['pt-BR']
        $this->assertEquals('Bolo de Maçã', $fresh->translations['pt-BR']['title']);

        // Second call hits cache without invoking AI again
        $second = $service->translate($fresh, 'pt-BR');
        $this->assertEquals('cached', $second['status']);
        $this->assertEquals(1, $fakeProvider->calls);
    }

    public function test_libretranslate_fallback_translates_and_applies_culinary_glossary(): void
    {
        // Clear any AI env keys in config so LibreTranslate path runs
        Config::set('services.ai', []);
        Config::set('services.recipe_catalog.libretranslate_url', 'https://libretranslate.example.org');

        Http::fake([
            'https://libretranslate.example.org/translate' => Http::sequence()
                ->push(['translatedText' => 'Bolo de Maçã'], 200)
                ->push(['translatedText' => 'Sobremesa clássica inglesa.'], 200)
                ->push(['translatedText' => 'Misture tudo e asse por 35 minutos.'], 200),
        ]);

        $recipe = $this->createEnglishCatalogRecipe();
        $service = new CatalogTranslationService();
        $result = $service->translate($recipe, 'pt-BR');

        $this->assertEquals('translated', $result['status']);
        $this->assertEquals('libretranslate', $result['translator']);

        $fresh = $recipe->fresh();
        $this->assertEquals('Bolo de Maçã', $fresh->translations['pt-BR']['title']);
        // Glossary overrides literal translations for common baking ingredients
        $this->assertEquals('Farinha de trigo', $fresh->translations['pt-BR']['ingredients'][0]['name']);
        $this->assertEquals('Fermento em pó', $fresh->translations['pt-BR']['ingredients'][2]['name']);
    }

    public function test_translate_endpoint_returns_503_when_no_provider_is_configured(): void
    {
        Config::set('services.ai', []);
        Config::set('services.recipe_catalog.libretranslate_url', null);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $recipe = $this->createEnglishCatalogRecipe();

        $this->postJson("/api/v1/catalog/recipes/{$recipe->id}/translate", [
            'target_locale' => 'pt-BR',
        ])->assertStatus(503)
            ->assertJsonStructure(['message']);
    }

    public function test_catalog_filters_by_language_source_and_matches_pt_br_pantry_after_translation(): void
    {
        $ptRecipe = CatalogRecipe::create([
            'slug' => 'bolo-cenoura-pt',
            'source' => 'curated_json',
            'license' => 'MIT',
            'language' => 'pt-BR',
            'content_hash' => hash('sha256', 'bolo-cenoura-pt'),
            'title' => 'Bolo de Cenoura',
            'category' => 'Bolos Caseiros',
            'yield_quantity' => 10,
            'yield_unit' => 'fatias',
            'prep_time_minutes' => 40,
            'vibe_tags' => ['clássico'],
            'ingredients' => [['name' => 'Farinha de trigo', 'quantity' => 240, 'unit' => 'g']],
            'instructions' => 'Asse.',
            'is_active' => true,
        ]);

        $enRecipe = $this->createEnglishCatalogRecipe();
        $enRecipe->translations = [
            'pt-BR' => [
                'title' => 'Bolo de Maçã',
                'description' => 'Sobremesa inglesa clássica.',
                'instructions' => 'Misture e asse.',
                'vibe_tags' => ['sobremesa'],
                'ingredients' => [
                    ['original_name' => 'Flour', 'name' => 'Farinha de trigo'],
                    ['original_name' => 'Butter', 'name' => 'Manteiga'],
                    ['original_name' => 'Baking Powder', 'name' => 'Fermento em pó'],
                ],
                'translator' => 'ai',
            ],
        ];
        $enRecipe->save();

        $user = User::factory()->create();
        Ingredient::create([
            'user_id' => $user->id,
            'name' => 'Farinha de trigo',
            'unit' => 'g',
            'package_quantity' => 1000,
            'package_cost_brl' => 5.50,
        ]);

        Sanctum::actingAs($user);

        // Filter by language=en & source=themealdb & search in PT-BR ("Maçã")
        $indexRes = $this->getJson('/api/v1/catalog/recipes?language=en&source=themealdb&q=' . urlencode('Maçã'));
        $indexRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Bolo de Maçã')
            ->assertJsonPath('data.0.language', 'en')
            ->assertJsonPath('data.0.is_translated', true)
            ->assertJsonPath('data.0.original.title', 'Apple Cake');

        // Show cross-references translated ingredient "Farinha de trigo" against PT-BR pantry
        $showRes = $this->getJson("/api/v1/catalog/recipes/{$enRecipe->id}");
        $showRes->assertStatus(200)
            ->assertJsonPath('pantry_preview.matched_count', 1);

        // Import localized version creates PT-BR recipe reusing existing Farinha de trigo
        $importRes = $this->postJson("/api/v1/catalog/recipes/{$enRecipe->id}/import");
        $importRes->assertStatus(201)
            ->assertJsonPath('data.name', 'Bolo de Maçã')
            ->assertJsonPath('meta.reused_ingredients_count', 1);

        // Import requesting original preserves English title
        $importOrigRes = $this->postJson("/api/v1/catalog/recipes/{$enRecipe->id}/import", [
            'original' => true,
        ]);
        $importOrigRes->assertStatus(201)
            ->assertJsonPath('data.name', 'Apple Cake');
    }

    public function test_cli_sync_with_translate_and_catalog_translate_commands(): void
    {
        $fakeProvider = new class implements AiProviderInterface {
            public function getName(): string
            {
                return 'fake-ai';
            }

            public function getModel(): string
            {
                return 'fake-model';
            }

            public function generateResponse(string $systemPrompt, array $messages, array $tools = []): array
            {
                return [
                    'reply' => json_encode([
                        'title' => 'Panqueca Apam Balik',
                        'description' => 'Receita internacional da Malásia.',
                        'instructions' => 'Misture leite, óleo e ovos.',
                        'vibe_tags' => ['sobremesa'],
                        'ingredients' => [
                            ['original_name' => 'Milk', 'name' => 'Leite'],
                            ['original_name' => 'Flour', 'name' => 'Farinha de trigo'],
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                    'tool_calls' => [],
                    'usage' => [],
                ];
            }

            public function streamResponse(string $systemPrompt, array $messages, array $tools = []): Generator
            {
                yield ['type' => 'text', 'content' => ''];
            }
        };

        $this->app->instance(AiProviderInterface::class, $fakeProvider);

        Http::fake([
            'https://www.themealdb.com/api/json/v1/1/filter.php*' => Http::response([
                'meals' => [['idMeal' => '53049', 'strMeal' => 'Apam balik']],
            ], 200),
            'https://www.themealdb.com/api/json/v1/1/lookup.php*' => Http::response([
                'meals' => [[
                    'idMeal' => '53049',
                    'strMeal' => 'Apam balik',
                    'strCategory' => 'Dessert',
                    'strArea' => 'Malaysian',
                    'strInstructions' => 'Mix milk, oil and egg together.',
                    'strIngredient1' => 'Milk',
                    'strMeasure1' => '200ml',
                    'strIngredient2' => 'Flour',
                    'strMeasure2' => '2 cups',
                ]],
            ], 200),
        ]);

        $this->artisan('catalog:sync', [
            '--source' => 'themealdb',
            '--category' => 'Dessert',
            '--limit' => 1,
            '--translate' => 'pt-BR',
        ])
            ->expectsOutputToContain('1 criada(s)')
            ->expectsOutputToContain('1 traduzida(s)')
            ->assertExitCode(0);

        $recipe = CatalogRecipe::where('slug', 'apam-balik')->firstOrFail();
        $this->assertEquals('en', $recipe->language);
        $this->assertEquals('Panqueca Apam Balik', $recipe->translations['pt-BR']['title']);

        // Also verify standalone catalog:translate on an untranslated recipe
        $this->createEnglishCatalogRecipe();
        $this->artisan('catalog:translate', ['--to' => 'pt-BR', '--source' => 'themealdb'])
            ->expectsOutputToContain('1 traduzida(s), 1 ignorada(s)/em cache')
            ->assertExitCode(0);
    }

    public function test_translate_endpoint_uses_authenticated_users_byok_credentials(): void
    {
        Config::set('services.ai', []);
        Config::set('services.recipe_catalog.libretranslate_url', null);

        $user = User::factory()->create();
        $user->aiCredential()->create([
            'is_active' => true,
            'preset' => 'anthropic',
            'protocol' => 'anthropic',
            'base_url' => 'https://api.anthropic.com/v1',
            'model' => 'claude-3-5-haiku-20241022',
            'api_key_encrypted' => 'sk-ant-user-byok-key-1234',
        ]);

        Http::fake([
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [[
                    'type' => 'text',
                    'text' => json_encode([
                        'title' => 'Bolo de Maçã BYOK',
                        'description' => 'Traduzido com chave própria.',
                        'instructions' => 'Misture tudo e asse.',
                        'vibe_tags' => ['sobremesa'],
                        'ingredients' => [
                            ['original_name' => 'Flour', 'name' => 'Farinha de trigo'],
                            ['original_name' => 'Butter', 'name' => 'Manteiga'],
                            ['original_name' => 'Baking Powder', 'name' => 'Fermento em pó'],
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                ]],
            ], 200),
        ]);

        Sanctum::actingAs($user);
        $recipe = $this->createEnglishCatalogRecipe();

        $this->postJson("/api/v1/catalog/recipes/{$recipe->id}/translate", [
            'target_locale' => 'pt-BR',
        ])->assertStatus(200)
            ->assertJsonPath('data.title', 'Bolo de Maçã BYOK')
            ->assertJsonPath('meta.translator', 'ai');
    }
}
