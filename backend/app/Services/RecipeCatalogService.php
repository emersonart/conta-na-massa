<?php

namespace App\Services;

use App\Models\CatalogRecipe;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecipeCatalogService
{
    protected CatalogTranslationService $translationService;

    public function __construct(
        protected CulinaryMeasureConverter $measureConverter,
        ?CatalogTranslationService $translationService = null
    ) {
        $this->translationService = $translationService ?? app(CatalogTranslationService::class);
    }

    /**
     * Search catalog recipes with optional pagination (used by API controller).
     */
    public function paginate(array $filters = [], int $perPage = 12, int $page = 1): LengthAwarePaginator
    {
        $filtered = $this->filterRecipes($filters);
        $total = $filtered->count();
        $perPage = min(50, max(1, $perPage));
        $page = max(1, $page);
        $items = $filtered->forPage($page, $perPage)->values();

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * Search top matching catalog recipes (used by AI Chef Vibe).
     */
    public function search(array $filters = [], int $limit = 5): Collection
    {
        return $this->filterRecipes($filters)->take(max(1, min(10, $limit)))->values();
    }

    /**
     * List available categories, vibe tags, languages and sources for UI filters.
     */
    public function listFacets(): array
    {
        $active = CatalogRecipe::where('is_active', true)
            ->get(['category', 'vibe_tags', 'language', 'source']);

        $categories = $active->pluck('category')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $languages = $active->pluck('language')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $sources = $active->pluck('source')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $tagCounts = [];
        foreach ($active as $recipe) {
            foreach ($recipe->vibe_tags ?? [] as $tag) {
                $t = trim((string) $tag);
                if ($t !== '') {
                    $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                }
            }
        }
        arsort($tagCounts);

        return [
            'categories' => $categories,
            'vibe_tags' => array_keys($tagCounts),
            'languages' => $languages,
            'sources' => $sources,
        ];
    }

    /**
     * Cross-reference a catalog recipe's ingredients against the user's pantry.
     */
    public function previewWithUserPantry(
        User $user,
        CatalogRecipe $catalogRecipe,
        ?string $locale = 'pt-BR',
        bool $preferOriginal = false
    ): array {
        $pantry = $user->ingredients()->get();
        $pantryByNormalized = [];
        foreach ($pantry as $ing) {
            $pantryByNormalized[$this->normalizeText($ing->name)][] = $ing;
        }

        $localized = $this->translationService->resolveLocalized($catalogRecipe, $locale, $preferOriginal);

        $matchedCount = 0;
        $missingIngredients = [];
        $estimatedCost = 0.0;
        $detailedIngredients = [];

        foreach ($localized['ingredients'] as $rawItem) {
            $name = (string) ($rawItem['name'] ?? '');
            $origName = (string) ($rawItem['original_name'] ?? $name);
            $qty = (float) ($rawItem['quantity'] ?? 0);
            $unit = (string) ($rawItem['unit'] ?? 'g');
            $displayQty = isset($rawItem['display_quantity']) ? (float) $rawItem['display_quantity'] : null;
            $displayUnit = $rawItem['display_unit'] ?? null;

            $dual = $this->measureConverter->formatDualDisplay($qty, $unit, $name, $displayQty, $displayUnit);
            $matched = $this->findMatchingPantryIngredient($name, $unit, $pantry, $pantryByNormalized);
            if ($matched === null && $origName !== $name) {
                $matched = $this->findMatchingPantryIngredient($origName, $unit, $pantry, $pantryByNormalized);
            }

            $itemCost = null;
            if ($matched !== null) {
                $matchedCount++;
                $convertedQty = $qty;
                if ($matched->unit !== $unit) {
                    $conv = $this->measureConverter->toBaseUnit($qty, $unit, $name, $matched->unit);
                    $convertedQty = $conv['base_quantity'];
                }
                $itemCost = round($convertedQty * (float) $matched->cost_per_unit_brl, 2);
                $estimatedCost += $itemCost;
            } else {
                $missingIngredients[] = $name;
            }

            $detailedIngredients[] = [
                'name' => $name,
                'original_name' => $origName,
                'quantity' => $qty,
                'unit' => $unit,
                'display_quantity' => $displayQty,
                'display_unit' => $displayUnit,
                'base_display' => $dual['base_display'],
                'household_display' => $dual['household_display'],
                'dual_display' => $dual['dual_display'],
                'in_pantry' => $matched !== null,
                'matched_ingredient_id' => $matched?->id,
                'matched_ingredient_name' => $matched?->name,
                'estimated_subtotal_brl' => $itemCost,
                'suggested_package_quantity' => $rawItem['suggested_package_quantity'] ?? null,
                'suggested_package_cost_brl' => $rawItem['suggested_package_cost_brl'] ?? null,
            ];
        }

        $totalIngredients = count($detailedIngredients);

        return [
            'matched_count' => $matchedCount,
            'total_ingredients' => $totalIngredients,
            'missing_ingredients' => $missingIngredients,
            'estimated_ingredients_cost_brl' => round($estimatedCost, 2),
            'ingredients' => $detailedIngredients,
        ];
    }

    /**
     * Import a catalog recipe into the authenticated user's personal recipes & pantry.
     *
     * @return array{recipe: Recipe, created_ingredients_count: int, reused_ingredients_count: int}
     */
    public function importToUser(
        User $user,
        CatalogRecipe $catalogRecipe,
        ?string $locale = 'pt-BR',
        bool $preferOriginal = false
    ): array {
        return DB::transaction(function () use ($user, $catalogRecipe, $locale, $preferOriginal) {
            $pantry = $user->ingredients()->get();
            $pantryByNormalized = [];
            foreach ($pantry as $ing) {
                $pantryByNormalized[$this->normalizeText($ing->name)][] = $ing;
            }

            $localized = $this->translationService->resolveLocalized($catalogRecipe, $locale, $preferOriginal);

            $notesParts = [];
            if (!empty($localized['instructions'])) {
                $notesParts[] = "Modo de Preparo:\n" . $localized['instructions'];
            }
            $notesParts[] = "Importado do Catálogo ({$catalogRecipe->category})";
            if (!empty($catalogRecipe->source_url)) {
                $notesParts[] = "Fonte: {$catalogRecipe->source_url} ({$catalogRecipe->license})";
            }

            $recipe = Recipe::create([
                'user_id' => $user->id,
                'name' => $localized['title'],
                'description' => $localized['description'],
                'yield_quantity' => max(1, (float) $catalogRecipe->yield_quantity),
                'yield_unit' => $catalogRecipe->yield_unit ?: 'porções',
                'prep_time_minutes' => max(0, (int) $catalogRecipe->prep_time_minutes),
                'notes' => implode("\n\n", $notesParts),
            ]);

            $createdCount = 0;
            $reusedCount = 0;
            $linkedIngredientIds = [];

            foreach ($localized['ingredients'] as $rawItem) {
                $name = trim((string) ($rawItem['name'] ?? ''));
                $origName = trim((string) ($rawItem['original_name'] ?? $name));
                if ($name === '') {
                    continue;
                }

                $qty = max(0.0001, (float) ($rawItem['quantity'] ?? 1));
                $unit = in_array($rawItem['unit'] ?? 'g', ['g', 'ml', 'un'], true) ? $rawItem['unit'] : 'g';
                $displayQty = isset($rawItem['display_quantity']) ? (float) $rawItem['display_quantity'] : null;
                $displayUnit = !empty($rawItem['display_unit'])
                    ? $this->measureConverter->normalizeUnit((string) $rawItem['display_unit'])
                    : null;

                $matched = $this->findMatchingPantryIngredient($name, $unit, $pantry, $pantryByNormalized);
                if ($matched === null && $origName !== $name) {
                    $matched = $this->findMatchingPantryIngredient($origName, $unit, $pantry, $pantryByNormalized);
                }

                if ($matched !== null) {
                    $reusedCount++;
                    $ingredient = $matched;
                } else {
                    $defaultPkgQty = $unit === 'un' ? 12 : 1000;
                    $pkgQty = isset($rawItem['suggested_package_quantity']) && (float) $rawItem['suggested_package_quantity'] > 0
                        ? (float) $rawItem['suggested_package_quantity']
                        : $defaultPkgQty;
                    $pkgCost = isset($rawItem['suggested_package_cost_brl']) && (float) $rawItem['suggested_package_cost_brl'] >= 0
                        ? (float) $rawItem['suggested_package_cost_brl']
                        : 0.0;

                    $ingredient = Ingredient::create([
                        'user_id' => $user->id,
                        'name' => $name,
                        'unit' => $unit,
                        'package_quantity' => $pkgQty,
                        'package_cost_brl' => $pkgCost,
                        'notes' => 'Importado do catálogo — atualizar preço pago',
                    ]);

                    $pantry->push($ingredient);
                    $pantryByNormalized[$this->normalizeText($ingredient->name)][] = $ingredient;
                    $createdCount++;
                }

                // Skip duplicate ingredient_id within the same recipe (unique constraint)
                if (in_array($ingredient->id, $linkedIngredientIds, true)) {
                    continue;
                }
                $linkedIngredientIds[] = $ingredient->id;

                $baseQty = $qty;
                if ($ingredient->unit !== $unit) {
                    $conv = $this->measureConverter->toBaseUnit($qty, $unit, $name, $ingredient->unit);
                    $baseQty = $conv['base_quantity'];
                }

                if ($displayUnit === $ingredient->unit) {
                    $displayQty = null;
                    $displayUnit = null;
                }

                RecipeIngredient::create([
                    'recipe_id' => $recipe->id,
                    'ingredient_id' => $ingredient->id,
                    'quantity' => $baseQty,
                    'display_quantity' => $displayQty,
                    'display_unit' => $displayUnit,
                ]);
            }

            $recipe->load('items.ingredient');

            return [
                'recipe' => $recipe,
                'created_ingredients_count' => $createdCount,
                'reused_ingredients_count' => $reusedCount,
            ];
        });
    }

    private function filterRecipes(array $filters): Collection
    {
        $query = CatalogRecipe::where('is_active', true);

        if (!empty($filters['category'])) {
            $query->where('category', (string) $filters['category']);
        }

        if (!empty($filters['language'])) {
            $query->where('language', (string) $filters['language']);
        }

        if (!empty($filters['source'])) {
            $query->where('source', (string) $filters['source']);
        }

        if (!empty($filters['difficulty'])) {
            $query->where('difficulty', (string) $filters['difficulty']);
        }

        if (!empty($filters['cost_tier'])) {
            $query->where('estimated_cost_tier', (string) $filters['cost_tier']);
        }

        if (!empty($filters['max_prep_minutes'])) {
            $query->where('prep_time_minutes', '<=', (int) $filters['max_prep_minutes']);
        }

        $recipes = $query->orderBy('title', 'asc')->get();

        $searchTerm = !empty($filters['q']) ? $this->normalizeText((string) $filters['q']) : '';
        $ingredientFilter = !empty($filters['ingredient']) ? $this->normalizeText((string) $filters['ingredient']) : '';
        $tagsFilter = $this->normalizeTagsFilter($filters['tags'] ?? []);
        $translationStatus = !empty($filters['translation_status']) ? (string) $filters['translation_status'] : null;
        $targetLocale = $this->translationService->normalizeLocale($filters['locale'] ?? 'pt-BR');

        return $recipes->filter(function (CatalogRecipe $recipe) use ($searchTerm, $ingredientFilter, $tagsFilter, $translationStatus, $targetLocale) {
            $localized = $this->translationService->resolveLocalized($recipe, $targetLocale, false);

            if ($translationStatus === 'translated' && !$localized['has_requested_translation']) {
                return false;
            }
            if ($translationStatus === 'untranslated' && $localized['has_requested_translation']) {
                return false;
            }

            if ($searchTerm !== '') {
                $haystackParts = [
                    $recipe->title,
                    $recipe->description ?? '',
                    $recipe->category,
                    implode(' ', $recipe->vibe_tags ?? []),
                    implode(' ', array_column($recipe->ingredients ?? [], 'name')),
                    $localized['title'],
                    $localized['description'] ?? '',
                    implode(' ', $localized['vibe_tags'] ?? []),
                    implode(' ', array_column($localized['ingredients'] ?? [], 'name')),
                ];
                $haystack = $this->normalizeText(implode(' ', $haystackParts));
                if (!str_contains($haystack, $searchTerm)) {
                    return false;
                }
            }

            if ($ingredientFilter !== '') {
                $ingredientNames = $this->normalizeText(implode(' ', array_merge(
                    array_column($recipe->ingredients ?? [], 'name'),
                    array_column($localized['ingredients'] ?? [], 'name')
                )));
                if (!str_contains($ingredientNames, $ingredientFilter)) {
                    return false;
                }
            }

            if (!empty($tagsFilter)) {
                $allTags = array_merge($recipe->vibe_tags ?? [], $localized['vibe_tags'] ?? []);
                $recipeTags = array_map(fn ($t) => $this->normalizeText((string) $t), $allTags);
                $hasMatch = false;
                foreach ($tagsFilter as $wanted) {
                    foreach ($recipeTags as $rt) {
                        if ($rt === $wanted || str_contains($rt, $wanted)) {
                            $hasMatch = true;
                            break 2;
                        }
                    }
                }
                if (!$hasMatch) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    private function normalizeTagsFilter(mixed $rawTags): array
    {
        if (is_string($rawTags)) {
            $rawTags = explode(',', $rawTags);
        }
        if (!is_array($rawTags)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($t) => $this->normalizeText((string) $t),
            $rawTags
        )));
    }

    private function findMatchingPantryIngredient(
        string $name,
        string $unit,
        Collection $pantry,
        array $pantryByNormalized
    ): ?Ingredient {
        $norm = $this->normalizeText($name);
        if ($norm === '') {
            return null;
        }

        // 1. Exact normalized match (preferring same unit)
        if (!empty($pantryByNormalized[$norm])) {
            foreach ($pantryByNormalized[$norm] as $candidate) {
                if ($candidate->unit === $unit) {
                    return $candidate;
                }
            }
            return $pantryByNormalized[$norm][0];
        }

        // 2. Partial containment match scoped strictly to this user's pantry
        foreach ($pantry as $candidate) {
            $candNorm = $this->normalizeText($candidate->name);
            if ($candNorm !== '' && (str_contains($candNorm, $norm) || str_contains($norm, $candNorm))) {
                return $candidate;
            }
        }

        return null;
    }

    private function normalizeText(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $map = [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ];

        return strtr($lower, $map);
    }
}
