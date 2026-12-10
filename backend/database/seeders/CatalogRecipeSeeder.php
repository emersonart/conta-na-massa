<?php

namespace Database\Seeders;

use App\Models\CatalogRecipe;
use App\Services\CulinaryMeasureConverter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogRecipeSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/catalog_recipes.json');
        if (!file_exists($path)) {
            return;
        }

        $items = json_decode((string) file_get_contents($path), true);
        if (!is_array($items)) {
            return;
        }

        $converter = app(CulinaryMeasureConverter::class);

        foreach ($items as $raw) {
            if (empty($raw['slug']) || empty($raw['title'])) {
                continue;
            }

            $ingredients = $this->normalizeIngredients($raw['ingredients'] ?? [], $converter);

            $payload = [
                'slug' => Str::slug((string) $raw['slug']),
                'source' => $raw['source'] ?? 'curated_json',
                'source_id' => $raw['source_id'] ?? $raw['slug'],
                'source_url' => $raw['source_url'] ?? null,
                'license' => $raw['license'] ?? 'MIT',
                'language' => $raw['language'] ?? 'pt-BR',
                'title' => trim((string) $raw['title']),
                'description' => $raw['description'] ?? null,
                'category' => trim((string) ($raw['category'] ?? 'Confeitaria')),
                'yield_quantity' => (float) ($raw['yield_quantity'] ?? 1),
                'yield_unit' => trim((string) ($raw['yield_unit'] ?? 'porções')),
                'prep_time_minutes' => (int) ($raw['prep_time_minutes'] ?? 30),
                'difficulty' => $raw['difficulty'] ?? 'facil',
                'estimated_cost_tier' => $raw['estimated_cost_tier'] ?? 'medio',
                'vibe_tags' => array_values(array_unique(array_map(fn ($t) => mb_strtolower(trim((string) $t), 'UTF-8'), $raw['vibe_tags'] ?? []))),
                'ingredients' => $ingredients,
                'instructions' => trim((string) ($raw['instructions'] ?? '')),
                'is_active' => $raw['is_active'] ?? true,
            ];

            $contentHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $existing = CatalogRecipe::where('slug', $payload['slug'])->first();
            if ($existing && $existing->content_hash === $contentHash) {
                continue;
            }

            $payload['content_hash'] = $contentHash;
            $payload['synced_at'] = now();

            if ($existing) {
                $existing->update($payload);
            } else {
                CatalogRecipe::create($payload);
            }
        }
    }

    private function normalizeIngredients(array $ingredients, CulinaryMeasureConverter $converter): array
    {
        $normalized = [];

        foreach ($ingredients as $ing) {
            if (empty($ing['name'])) {
                continue;
            }

            $name = trim((string) $ing['name']);
            $unit = in_array($ing['unit'] ?? 'g', ['g', 'ml', 'un'], true) ? $ing['unit'] : 'g';
            $qty = max(0.01, (float) ($ing['quantity'] ?? 1));
            $displayQty = isset($ing['display_quantity']) ? (float) $ing['display_quantity'] : null;
            $displayUnit = !empty($ing['display_unit']) ? $converter->normalizeUnit((string) $ing['display_unit']) : null;

            if ($displayQty === null || $displayUnit === null) {
                $eq = $converter->toHouseholdEquivalent($qty, $unit, $name);
                if ($eq !== null) {
                    $displayQty = $eq['quantity'];
                    $displayUnit = $eq['unit'];
                }
            }

            $normalized[] = [
                'name' => $name,
                'quantity' => $qty,
                'unit' => $unit,
                'display_quantity' => $displayQty,
                'display_unit' => $displayUnit,
                'suggested_package_quantity' => isset($ing['suggested_package_quantity']) ? (float) $ing['suggested_package_quantity'] : null,
                'suggested_package_cost_brl' => isset($ing['suggested_package_cost_brl']) ? (float) $ing['suggested_package_cost_brl'] : null,
            ];
        }

        return $normalized;
    }
}
