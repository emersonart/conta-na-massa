<?php

namespace App\Http\Resources;

use App\Services\CatalogTranslationService;
use App\Services\CulinaryMeasureConverter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogRecipeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $converter = app(CulinaryMeasureConverter::class);
        $translator = app(CatalogTranslationService::class);

        $locale = $request->input('locale', 'pt-BR');
        $preferOriginal = $request->boolean('original', false);
        $localized = $translator->resolveLocalized($this->resource, is_string($locale) ? $locale : 'pt-BR', $preferOriginal);

        $formatIngredients = function (array $items) use ($converter): array {
            return collect($items)->map(function ($item) use ($converter) {
                $name = (string) ($item['name'] ?? '');
                $qty = (float) ($item['quantity'] ?? 0);
                $unit = (string) ($item['unit'] ?? 'g');
                $displayQty = isset($item['display_quantity']) ? (float) $item['display_quantity'] : null;
                $displayUnit = $item['display_unit'] ?? null;

                $dual = $converter->formatDualDisplay($qty, $unit, $name, $displayQty, $displayUnit);

                return [
                    'name' => $name,
                    'original_name' => (string) ($item['original_name'] ?? $name),
                    'quantity' => $qty,
                    'unit' => $unit,
                    'display_quantity' => $displayQty,
                    'display_unit' => $displayUnit,
                    'base_display' => $dual['base_display'],
                    'household_display' => $dual['household_display'],
                    'dual_display' => $dual['dual_display'],
                    'suggested_package_quantity' => $item['suggested_package_quantity'] ?? null,
                    'suggested_package_cost_brl' => $item['suggested_package_cost_brl'] ?? null,
                ];
            })->values()->all();
        };

        $ingredients = $formatIngredients($localized['ingredients']);
        $originalBlock = null;
        if (!empty($localized['available_translations'])) {
            $originalBlock = [
                'title' => $this->title,
                'description' => $this->description,
                'instructions' => $this->instructions,
                'vibe_tags' => $this->vibe_tags ?? [],
                'ingredients' => $formatIngredients($this->ingredients ?? []),
            ];
        }

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'source' => $this->source,
            'source_url' => $this->source_url,
            'license' => $this->license,
            'language' => $localized['language'],
            'display_language' => $localized['display_language'],
            'is_translated' => $localized['is_translated'],
            'available_translations' => $localized['available_translations'],
            'has_requested_translation' => $localized['has_requested_translation'],
            'title' => $localized['title'],
            'description' => $localized['description'],
            'category' => $this->category,
            'yield_quantity' => (float) $this->yield_quantity,
            'yield_unit' => $this->yield_unit,
            'prep_time_minutes' => (int) $this->prep_time_minutes,
            'difficulty' => $this->difficulty,
            'estimated_cost_tier' => $this->estimated_cost_tier,
            'vibe_tags' => $localized['vibe_tags'],
            'ingredients' => $ingredients,
            'instructions' => $localized['instructions'],
            'original' => $originalBlock,
            'synced_at' => $this->synced_at?->toISOString(),
        ];
    }
}
