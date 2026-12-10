<?php

namespace Tests\Feature;

use App\Models\CatalogRecipe;
use App\Models\Ingredient;
use App\Models\User;
use Database\Seeders\CatalogRecipeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogRecipeTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_seeder_is_idempotent_and_populates_curated_recipes(): void
    {
        $this->seed(CatalogRecipeSeeder::class);
        $firstCount = CatalogRecipe::count();
        $this->assertGreaterThanOrEqual(30, $firstCount);

        // Running a second time must not duplicate records
        $this->seed(CatalogRecipeSeeder::class);
        $this->assertEquals($firstCount, CatalogRecipe::count());
    }

    public function test_user_can_search_and_filter_catalog_recipes(): void
    {
        $this->seed(CatalogRecipeSeeder::class);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Search by query (accent-insensitive)
        $resQuery = $this->getJson('/api/v1/catalog/recipes?q=ninho');
        $resQuery->assertStatus(200)
            ->assertJsonStructure(['data', 'meta' => ['facets' => ['categories', 'vibe_tags']]]);
        $titles = collect($resQuery->json('data'))->pluck('title')->all();
        $this->assertContains('Bolo no Pote de Ninho com Morango', $titles);

        // Filter by category and max_prep_minutes
        $resCat = $this->getJson('/api/v1/catalog/recipes?category=' . urlencode('Doces de Festa') . '&max_prep_minutes=30');
        $resCat->assertStatus(200);
        foreach ($resCat->json('data') as $recipe) {
            $this->assertEquals('Doces de Festa', $recipe['category']);
            $this->assertLessThanOrEqual(30, $recipe['prep_time_minutes']);
        }

        // Filter by vibe_tags and ingredient
        $resTags = $this->getJson('/api/v1/catalog/recipes?tags=' . urlencode('alta margem') . '&ingredient=' . urlencode('Leite condensado'));
        $resTags->assertStatus(200);
        $this->assertNotEmpty($resTags->json('data'));
    }

    public function test_catalog_show_cross_references_only_authenticated_users_pantry(): void
    {
        $this->seed(CatalogRecipeSeeder::class);
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        // Other user has Leite condensado; owner only has Farinha de trigo
        Ingredient::create([
            'user_id' => $otherUser->id,
            'name' => 'Leite condensado',
            'unit' => 'g',
            'package_quantity' => 395,
            'package_cost_brl' => 7.00,
        ]);

        Ingredient::create([
            'user_id' => $owner->id,
            'name' => 'Farinha de trigo',
            'unit' => 'g',
            'package_quantity' => 1000,
            'package_cost_brl' => 5.00,
        ]);

        $catalogRecipe = CatalogRecipe::where('slug', 'bolo-pote-ninho-morango')->firstOrFail();

        Sanctum::actingAs($owner);
        $res = $this->getJson("/api/v1/catalog/recipes/{$catalogRecipe->id}");
        $res->assertStatus(200)
            ->assertJsonPath('pantry_preview.matched_count', 1);

        $ingredients = collect($res->json('pantry_preview.ingredients'));
        $condensed = $ingredients->firstWhere('name', 'Leite condensado');
        $flour = $ingredients->firstWhere('name', 'Farinha de trigo');

        $this->assertFalse($condensed['in_pantry']);
        $this->assertTrue($flour['in_pantry']);
        $this->assertStringContainsString('240 g', $flour['dual_display']);
        $this->assertStringContainsString('2 xícaras', $flour['dual_display']);
    }

    public function test_user_can_import_catalog_recipe_reusing_own_pantry_ingredients(): void
    {
        $this->seed(CatalogRecipeSeeder::class);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $otherIng = Ingredient::create([
            'user_id' => $otherUser->id,
            'name' => 'Leite condensado',
            'unit' => 'g',
            'package_quantity' => 395,
            'package_cost_brl' => 99.00,
        ]);

        $userIng = Ingredient::create([
            'user_id' => $user->id,
            'name' => 'Leite condensado',
            'unit' => 'g',
            'package_quantity' => 395,
            'package_cost_brl' => 6.50,
        ]);

        $catalogRecipe = CatalogRecipe::where('slug', 'brigadeiro-gourmet-tradicional')->firstOrFail();

        Sanctum::actingAs($user);
        $res = $this->postJson("/api/v1/catalog/recipes/{$catalogRecipe->id}/import");
        $res->assertStatus(201)
            ->assertJsonPath('data.name', 'Brigadeiro Gourmet Tradicional')
            ->assertJsonPath('meta.reused_ingredients_count', 1)
            ->assertJsonPath('meta.created_ingredients_count', 4);

        $recipeId = $res->json('data.id');

        $this->assertDatabaseHas('recipes', [
            'id' => $recipeId,
            'user_id' => $user->id,
            'name' => 'Brigadeiro Gourmet Tradicional',
        ]);

        // Must reuse $userIng, never $otherIng
        $this->assertDatabaseHas('recipe_ingredients', [
            'recipe_id' => $recipeId,
            'ingredient_id' => $userIng->id,
            'display_quantity' => 1.0,
            'display_unit' => 'lata',
        ]);

        $this->assertDatabaseMissing('recipe_ingredients', [
            'recipe_id' => $recipeId,
            'ingredient_id' => $otherIng->id,
        ]);
    }
}
