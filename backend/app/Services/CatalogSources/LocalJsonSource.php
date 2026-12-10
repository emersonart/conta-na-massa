<?php

namespace App\Services\CatalogSources;

use App\Services\CulinaryMeasureConverter;
use Illuminate\Support\Str;
use RuntimeException;

class LocalJsonSource implements RecipeSourceInterface
{
    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    public function getName(): string
    {
        return 'curated_json';
    }

    public function fetch(array $options = []): iterable
    {
        $path = $options['path'] ?? database_path('data/catalog_recipes.json');
        if (!is_string($path) || !file_exists($path)) {
            throw new RuntimeException("Arquivo JSON do catálogo não encontrado: {$path}");
        }

        $items = json_decode((string) file_get_contents($path), true);
        if (!is_array($items)) {
            throw new RuntimeException("JSON inválido no arquivo: {$path}");
        }

        return $this->mapItems($items, $this->getName(), $options['source_url'] ?? null);
    }

    /**
     * Map an array of raw JSON recipe entries into normalized CatalogRecipeData DTOs.
     *
     * @return array<int, CatalogRecipeData>
     */
    public function mapItems(array $items, string $defaultSource, ?string $defaultSourceUrl = null): array
    {
        $mapped = [];

        foreach ($items as $raw) {
            if (!is_array($raw) || empty($raw['title'])) {
                continue;
            }

            $title = trim((string) $raw['title']);
            $slug = !empty($raw['slug']) ? Str::slug((string) $raw['slug']) : Str::slug($title);

            $mapped[] = new CatalogRecipeData(
                slug: $slug,
                source: (string) ($raw['source'] ?? $defaultSource),
                sourceId: (string) ($raw['source_id'] ?? $slug),
                sourceUrl: $raw['source_url'] ?? $defaultSourceUrl,
                license: (string) ($raw['license'] ?? 'MIT'),
                title: $title,
                description: $raw['description'] ?? null,
                category: (string) ($raw['category'] ?? 'Confeitaria'),
                yieldQuantity: (float) ($raw['yield_quantity'] ?? 1),
                yieldUnit: (string) ($raw['yield_unit'] ?? 'porções'),
                prepTimeMinutes: (int) ($raw['prep_time_minutes'] ?? 30),
                difficulty: (string) ($raw['difficulty'] ?? 'facil'),
                estimatedCostTier: (string) ($raw['estimated_cost_tier'] ?? 'medio'),
                vibeTags: is_array($raw['vibe_tags'] ?? null) ? $raw['vibe_tags'] : [],
                ingredients: $this->normalizeIngredients($raw['ingredients'] ?? []),
                instructions: (string) ($raw['instructions'] ?? ''),
                isActive: (bool) ($raw['is_active'] ?? true),
                language: (string) ($raw['language'] ?? 'pt-BR'),
            );
        }

        return $mapped;
    }

    private function normalizeIngredients(array $ingredients): array
    {
        $result = [];

        foreach ($ingredients as $ing) {
            if (!is_array($ing) || empty($ing['name'])) {
                continue;
            }

            $name = trim((string) $ing['name']);
            $rawUnit = (string) ($ing['unit'] ?? 'g');
            $targetBase = in_array($rawUnit, ['g', 'ml', 'un'], true) ? $rawUnit : 'g';
            $qty = max(0.01, (float) ($ing['quantity'] ?? 1));

            $displayQty = isset($ing['display_quantity']) ? (float) $ing['display_quantity'] : null;
            $displayUnit = !empty($ing['display_unit'])
                ? $this->measureConverter->normalizeUnit((string) $ing['display_unit'])
                : null;

            if ($displayQty === null || $displayUnit === null) {
                $eq = $this->measureConverter->toHouseholdEquivalent($qty, $targetBase, $name);
                if ($eq !== null) {
                    $displayQty = $eq['quantity'];
                    $displayUnit = $eq['unit'];
                }
            }

            $result[] = [
                'name' => $name,
                'quantity' => $qty,
                'unit' => $targetBase,
                'display_quantity' => $displayQty,
                'display_unit' => $displayUnit,
                'suggested_package_quantity' => isset($ing['suggested_package_quantity']) ? (float) $ing['suggested_package_quantity'] : null,
                'suggested_package_cost_brl' => isset($ing['suggested_package_cost_brl']) ? (float) $ing['suggested_package_cost_brl'] : null,
            ];
        }

        return $result;
    }
}
