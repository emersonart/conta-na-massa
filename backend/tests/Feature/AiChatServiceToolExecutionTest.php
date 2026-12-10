<?php

namespace Tests\Feature;

use App\Models\CatalogRecipe;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\AiChatService;
use App\Services\AiUserProfileService;
use Database\Seeders\CatalogRecipeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class AiChatServiceToolExecutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reproduces_original_type_error_when_null_passed_as_argument_4(): void
    {
        $user = User::factory()->create();
        $service = new AiChatService(new AiUserProfileService());

        $reflection = new ReflectionMethod($service, 'executeToolCallsStream');

        if (count($reflection->getParameters()) === 4) {
            $this->expectException(\TypeError::class);
            $this->expectExceptionMessage('Argument #4 ($yieldTarget) must be of type Generator, null given');
            $dummy = null;
            $args = [$user, 'session-test-uuid', [], &$dummy];
            $reflection->invokeArgs($service, $args);
        } else {
            $this->markTestSkipped('Parameter 4 has already been removed.');
        }
    }

    public function test_execute_tool_calls_stream_accepts_three_arguments_without_type_error(): void
    {
        $user = User::factory()->create();
        $service = new AiChatService(new AiUserProfileService());

        $reflection = new ReflectionMethod($service, 'executeToolCallsStream');

        // Verify the method signature only requires 3 parameters (user, sessionId, toolCalls)
        $this->assertCount(
            3,
            $reflection->getParameters(),
            'executeToolCallsStream should accept exactly 3 arguments without requiring an unused Generator parameter'
        );

        $toolCalls = [
            [
                'id' => 'call_1',
                'name' => 'create_ingredient',
                'arguments' => [
                    'name' => 'Leite Ninho',
                    'unit' => 'g',
                    'package_quantity' => 1000,
                    'package_cost_brl' => 38.50,
                ],
            ],
        ];

        // Invoke executeToolCallsStream with only ($user, $sessionId, $toolCalls)
        $batch = $reflection->invoke($service, $user, 'session-test-uuid', $toolCalls);

        $this->assertIsArray($batch);
        $this->assertArrayHasKey('executed', $batch);
        $this->assertArrayHasKey('results', $batch);
        $this->assertArrayHasKey('roundTripMessages', $batch);
        $this->assertCount(1, $batch['executed']);
        $this->assertEquals('create_ingredient', $batch['executed'][0]['type']);

        $this->assertDatabaseHas('ingredients', [
            'user_id' => $user->id,
            'name' => 'Leite Ninho',
        ]);
    }

    public function test_vibe_can_convert_culinary_measure_and_create_recipe_with_informal_quantities(): void
    {
        $user = User::factory()->create();
        $service = new AiChatService(new AiUserProfileService());
        $reflection = new ReflectionMethod($service, 'executeToolCallsStream');

        $toolCalls = [
            [
                'id' => 'call_conv',
                'name' => 'convert_culinary_measure',
                'arguments' => [
                    'ingredient_name' => 'Farinha de Trigo',
                    'target_base_unit' => 'g',
                    'informal_text' => '2 xícaras',
                ],
            ],
            [
                'id' => 'call_recipe',
                'name' => 'create_recipe',
                'arguments' => [
                    'name' => 'Bolo Simples da Vibe',
                    'yield_quantity' => 8,
                    'yield_unit' => 'fatias',
                    'prep_time_minutes' => 40,
                    'items' => [
                        [
                            'ingredient_name' => 'Farinha de Trigo',
                            'unit' => 'g',
                            'informal_quantity' => '2 xícaras',
                            'package_quantity' => 1000,
                            'package_cost_brl' => 6.00,
                        ],
                    ],
                ],
            ],
        ];

        $batch = $reflection->invoke($service, $user, 'session-measure-uuid', $toolCalls);

        $this->assertCount(2, $batch['executed']);
        $this->assertEquals('convert_culinary_measure', $batch['executed'][0]['type']);
        $this->assertEquals(240.0, $batch['executed'][0]['base_quantity']);
        $this->assertEquals('240 g (2 xícaras)', $batch['executed'][0]['dual_display']);

        $this->assertEquals('create_recipe', $batch['executed'][1]['type']);
        $this->assertDatabaseHas('recipe_ingredients', [
            'quantity' => 240.0,
            'display_quantity' => 2.0,
            'display_unit' => 'xicara',
        ]);
    }

    public function test_vibe_can_search_and_import_catalog_recipes_with_pantry_matching(): void
    {
        $this->seed(CatalogRecipeSeeder::class);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Ingredient::create([
            'user_id' => $otherUser->id,
            'name' => 'Creme de leite',
            'unit' => 'g',
            'package_quantity' => 200,
            'package_cost_brl' => 50.00,
        ]);

        $leiteCondensado = Ingredient::create([
            'user_id' => $user->id,
            'name' => 'Leite condensado',
            'unit' => 'g',
            'package_quantity' => 395,
            'package_cost_brl' => 6.50,
        ]);

        $service = new AiChatService(new AiUserProfileService());
        $reflection = new ReflectionMethod($service, 'executeToolCallsStream');

        $searchBatch = $reflection->invoke($service, $user, 'session-catalog-search', [
            [
                'id' => 'call_search',
                'name' => 'search_catalog_recipes',
                'arguments' => [
                    'tags' => ['alta margem'],
                    'ingredient' => 'Leite condensado',
                    'limit' => 3,
                ],
            ],
        ]);

        $this->assertCount(1, $searchBatch['executed']);
        $searchResult = $searchBatch['executed'][0];
        $this->assertEquals('search_catalog_recipes', $searchResult['type']);
        $this->assertGreaterThan(0, $searchResult['count']);

        $first = $searchResult['recipes'][0];
        $this->assertGreaterThanOrEqual(1, $first['matched_pantry_count']);
        $this->assertArrayHasKey('dual_display', $first['ingredients'][0]);

        // Test import by UUID and by slug
        $catalogBySlug = CatalogRecipe::where('slug', 'palha-italiana-classica')->firstOrFail();

        $importBatch = $reflection->invoke($service, $user, 'session-catalog-import', [
            [
                'id' => 'call_import_uuid',
                'name' => 'import_catalog_recipe',
                'arguments' => [
                    'catalog_recipe_id' => $first['id'],
                ],
            ],
            [
                'id' => 'call_import_slug',
                'name' => 'import_catalog_recipe',
                'arguments' => [
                    'catalog_recipe_id' => $catalogBySlug->slug,
                ],
            ],
        ]);

        $this->assertCount(2, $importBatch['executed']);
        $this->assertEquals('imported', $importBatch['executed'][0]['status']);
        $this->assertEquals('imported', $importBatch['executed'][1]['status']);
        $this->assertEquals('Palha Italiana Clássica', $importBatch['executed'][1]['name']);
        $this->assertGreaterThanOrEqual(1, $importBatch['executed'][1]['reused_ingredients_count']);

        $this->assertDatabaseHas('recipe_ingredients', [
            'recipe_id' => $importBatch['executed'][1]['recipe_id'],
            'ingredient_id' => $leiteCondensado->id,
        ]);

        $this->assertDatabaseHas('recipes', [
            'user_id' => $user->id,
            'name' => 'Palha Italiana Clássica',
        ]);
        $this->assertDatabaseMissing('recipes', [
            'user_id' => $otherUser->id,
            'name' => 'Palha Italiana Clássica',
        ]);
    }
}
