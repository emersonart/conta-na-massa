<?php

namespace App\Services;

use App\Models\CatalogRecipe;
use App\Services\CatalogSources\CatalogRecipeData;
use App\Services\CatalogSources\RecipeSourceInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

class CatalogSyncService
{
    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    /**
     * Synchronize recipes from a given source adapter into catalog_recipes.
     *
     * @param array<string, mixed> $options
     * @return array{created: int, updated: int, skipped: int, failed: int, dry_run: bool}
     */
    public function sync(RecipeSourceInterface $source, array $options = [], bool $dryRun = false): array
    {
        $stats = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'dry_run' => $dryRun,
        ];

        $items = $source->fetch($options);

        foreach ($items as $item) {
            try {
                if (!$item instanceof CatalogRecipeData) {
                    $stats['failed']++;
                    continue;
                }

                $normalizedDto = $this->normalizeIngredientDisplays($item);
                $payload = $normalizedDto->toArray();
                $contentHash = $normalizedDto->contentHash();

                $existing = CatalogRecipe::where('slug', $payload['slug'])->first();

                if ($existing && $existing->content_hash === $contentHash) {
                    $stats['skipped']++;
                    continue;
                }

                if ($dryRun) {
                    if ($existing) {
                        $stats['updated']++;
                    } else {
                        $stats['created']++;
                    }
                    continue;
                }

                $payload['content_hash'] = $contentHash;
                $payload['synced_at'] = now();

                if ($existing) {
                    $existing->update($payload);
                    $stats['updated']++;
                } else {
                    CatalogRecipe::create($payload);
                    $stats['created']++;
                }
            } catch (Throwable $e) {
                $stats['failed']++;
                Log::warning('CatalogSyncService: falha ao processar receita', [
                    'source' => $source->getName(),
                    'slug' => $item instanceof CatalogRecipeData ? $item->slug : null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    private function normalizeIngredientDisplays(CatalogRecipeData $item): CatalogRecipeData
    {
        $normalizedIngredients = [];

        foreach ($item->ingredients as $ing) {
            if (empty($ing['name'])) {
                continue;
            }

            $name = trim((string) $ing['name']);
            $unit = in_array($ing['unit'] ?? 'g', ['g', 'ml', 'un'], true) ? $ing['unit'] : 'g';
            $qty = max(0.01, (float) ($ing['quantity'] ?? 1));

            $displayQty = isset($ing['display_quantity']) ? (float) $ing['display_quantity'] : null;
            $displayUnit = !empty($ing['display_unit'])
                ? $this->measureConverter->normalizeUnit((string) $ing['display_unit'])
                : null;

            if ($displayQty === null || $displayUnit === null) {
                $eq = $this->measureConverter->toHouseholdEquivalent($qty, $unit, $name);
                if ($eq !== null) {
                    $displayQty = $eq['quantity'];
                    $displayUnit = $eq['unit'];
                }
            }

            $entry = [
                'name' => $name,
                'quantity' => $qty,
                'unit' => $unit,
                'display_quantity' => $displayQty,
                'display_unit' => $displayUnit,
            ];

            if (isset($ing['suggested_package_quantity'])) {
                $entry['suggested_package_quantity'] = (float) $ing['suggested_package_quantity'];
            }
            if (isset($ing['suggested_package_cost_brl'])) {
                $entry['suggested_package_cost_brl'] = (float) $ing['suggested_package_cost_brl'];
            }

            $normalizedIngredients[] = $entry;
        }

        return new CatalogRecipeData(
            slug: $item->slug,
            source: $item->source,
            sourceId: $item->sourceId,
            sourceUrl: $item->sourceUrl,
            license: $item->license,
            title: $item->title,
            description: $item->description,
            category: $item->category,
            yieldQuantity: $item->yieldQuantity,
            yieldUnit: $item->yieldUnit,
            prepTimeMinutes: $item->prepTimeMinutes,
            difficulty: $item->difficulty,
            estimatedCostTier: $item->estimatedCostTier,
            vibeTags: $item->vibeTags,
            ingredients: $normalizedIngredients,
            instructions: $item->instructions,
            isActive: $item->isActive,
        );
    }
}
