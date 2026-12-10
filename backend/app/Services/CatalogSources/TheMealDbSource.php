<?php

namespace App\Services\CatalogSources;

use App\Services\CulinaryMeasureConverter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class TheMealDbSource implements RecipeSourceInterface
{
    private const BASE_URL = 'https://www.themealdb.com/api/json/v1/1';

    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    public function getName(): string
    {
        return 'themealdb';
    }

    public function fetch(array $options = []): iterable
    {
        $category = trim((string) ($options['category'] ?? 'Dessert')) ?: 'Dessert';
        $limit = min(30, max(1, (int) ($options['limit'] ?? 15)));

        $filterResponse = Http::timeout(15)
            ->acceptJson()
            ->withUserAgent('ContaNaMassa/1.0 (OpenSource Recipe Sync)')
            ->get(self::BASE_URL . '/filter.php', ['c' => $category]);

        if (!$filterResponse->successful()) {
            throw new RuntimeException("Falha ao consultar TheMealDB (HTTP {$filterResponse->status()}).");
        }

        $meals = $filterResponse->json('meals', []);
        if (!is_array($meals) || empty($meals)) {
            return [];
        }

        $results = [];
        foreach (array_slice($meals, 0, $limit) as $summary) {
            $mealId = (string) ($summary['idMeal'] ?? '');
            if ($mealId === '') {
                continue;
            }

            $lookupResponse = Http::timeout(15)
                ->acceptJson()
                ->withUserAgent('ContaNaMassa/1.0 (OpenSource Recipe Sync)')
                ->get(self::BASE_URL . '/lookup.php', ['i' => $mealId]);

            if (!$lookupResponse->successful()) {
                continue;
            }

            $meal = $lookupResponse->json('meals.0');
            if (!is_array($meal) || empty($meal['strMeal'])) {
                continue;
            }

            $dto = $this->mapMeal($meal);
            if ($dto !== null) {
                $results[] = $dto;
            }
        }

        return $results;
    }

    private function mapMeal(array $meal): ?CatalogRecipeData
    {
        $ingredients = [];

        for ($i = 1; $i <= 20; $i++) {
            $name = trim((string) ($meal["strIngredient{$i}"] ?? ''));
            if ($name === '') {
                continue;
            }

            $measure = trim((string) ($meal["strMeasure{$i}"] ?? ''));
            $ingredients[] = $this->convertIngredient($name, $measure);
        }

        if (empty($ingredients)) {
            return null;
        }

        $title = trim((string) $meal['strMeal']);
        $mealId = (string) $meal['idMeal'];
        $rawCategory = trim((string) ($meal['strCategory'] ?? 'Dessert'));
        $area = trim((string) ($meal['strArea'] ?? ''));

        $mappedCategory = match (strtolower($rawCategory)) {
            'dessert' => 'Sobremesas',
            'breakfast' => 'Panificação',
            default => $rawCategory ?: 'Internacional',
        };

        $tags = ['themealdb', mb_strtolower($mappedCategory, 'UTF-8')];
        if ($area !== '') {
            $tags[] = mb_strtolower($area, 'UTF-8');
        }
        if (!empty($meal['strTags'])) {
            foreach (explode(',', (string) $meal['strTags']) as $t) {
                $cleanTag = trim($t);
                if ($cleanTag !== '') {
                    $tags[] = mb_strtolower($cleanTag, 'UTF-8');
                }
            }
        }

        return new CatalogRecipeData(
            slug: Str::slug($title),
            source: $this->getName(),
            sourceId: $mealId,
            sourceUrl: "https://www.themealdb.com/meal/{$mealId}",
            license: 'TheMealDB Public API',
            title: $title,
            description: $area !== ''
                ? "Receita internacional ({$area}) importada via TheMealDB."
                : 'Receita importada via TheMealDB.',
            category: $mappedCategory,
            yieldQuantity: 4.0,
            yieldUnit: 'porções',
            prepTimeMinutes: 45,
            difficulty: 'medio',
            estimatedCostTier: 'medio',
            vibeTags: array_values(array_unique($tags)),
            ingredients: $ingredients,
            instructions: trim((string) ($meal['strInstructions'] ?? '')),
            language: 'en',
        );
    }

    private function convertIngredient(string $name, string $measure): array
    {
        $lowerName = strtolower($name);
        $lowerMeasure = strtolower($measure);

        $targetBase = (preg_match('/\b(milk|water|cream|oil|juice|ml|l)\b/', $lowerName . ' ' . $lowerMeasure)
            && !str_contains($lowerName, 'powder'))
            ? 'ml'
            : ((preg_match('/\b(egg|eggs)\b/', $lowerName) && $measure === '') ? 'un' : 'g');

        if ($measure !== '') {
            $parsed = $this->measureConverter->parseInformalMeasure($measure, $name, $targetBase);
            if ($parsed !== null) {
                return [
                    'name' => $name,
                    'quantity' => $parsed['base_quantity'],
                    'unit' => $parsed['base_unit'],
                    'display_quantity' => $parsed['display_unit'] !== $parsed['base_unit'] ? $parsed['display_quantity'] : null,
                    'display_unit' => $parsed['display_unit'] !== $parsed['base_unit'] ? $parsed['display_unit'] : null,
                ];
            }
        }

        return [
            'name' => $name,
            'quantity' => 1.0,
            'unit' => 'un',
            'display_quantity' => null,
            'display_unit' => null,
        ];
    }
}
