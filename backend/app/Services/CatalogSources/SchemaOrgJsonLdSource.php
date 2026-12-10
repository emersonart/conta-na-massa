<?php

namespace App\Services\CatalogSources;

use App\Services\CulinaryMeasureConverter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class SchemaOrgJsonLdSource implements RecipeSourceInterface
{
    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    public function getName(): string
    {
        return 'schema_org';
    }

    public function fetch(array $options = []): iterable
    {
        $url = SafeUrlValidator::validate((string) ($options['url'] ?? ''));
        $categoryOverride = $options['category'] ?? null;

        $response = Http::timeout(15)
            ->withUserAgent('ContaNaMassa/1.0 (OpenSource Recipe Sync)')
            ->get($url);

        if (!$response->successful()) {
            throw new RuntimeException("Falha ao acessar URL (HTTP {$response->status()}).");
        }

        $html = $response->body();
        $recipeNode = $this->extractRecipeJsonLd($html);
        if ($recipeNode === null) {
            throw new RuntimeException('Nenhum bloco Schema.org Recipe (JSON-LD) encontrado na página.');
        }

        return [$this->mapRecipeNode($recipeNode, $url, $categoryOverride)];
    }

    private function extractRecipeJsonLd(string $html): ?array
    {
        if (!preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            return null;
        }

        foreach ($matches[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            if (!is_array($decoded)) {
                continue;
            }

            $found = $this->findRecipeNodeRecursive($decoded);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function findRecipeNodeRecursive(array $node): ?array
    {
        if (isset($node['@type'])) {
            $types = is_array($node['@type']) ? $node['@type'] : [$node['@type']];
            foreach ($types as $type) {
                if (is_string($type) && str_contains(strtolower($type), 'recipe')) {
                    return $node;
                }
            }
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $found = $this->findRecipeNodeRecursive($value);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function mapRecipeNode(array $node, string $url, ?string $categoryOverride): CatalogRecipeData
    {
        $title = trim(html_entity_decode((string) ($node['name'] ?? 'Receita Importada'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $description = isset($node['description'])
            ? trim(html_entity_decode(strip_tags((string) $node['description']), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : null;

        $category = $categoryOverride ?: $this->extractCategory($node['recipeCategory'] ?? 'Geral');
        [$yieldQty, $yieldUnit] = $this->parseYield($node['recipeYield'] ?? '1 porção');
        $prepMinutes = $this->parseIsoDuration((string) ($node['totalTime'] ?? $node['prepTime'] ?? 'PT30M'));

        $ingredients = $this->parseIngredients($node['recipeIngredient'] ?? []);
        $instructions = $this->parseInstructions($node['recipeInstructions'] ?? '');
        $language = $this->normalizeLanguage($node['inLanguage'] ?? 'pt-BR');

        $slug = Str::slug($title);

        return new CatalogRecipeData(
            slug: $slug,
            source: $this->getName(),
            sourceId: $slug,
            sourceUrl: $url,
            license: 'External Source (URL)',
            title: $title,
            description: $description,
            category: $category,
            yieldQuantity: $yieldQty,
            yieldUnit: $yieldUnit,
            prepTimeMinutes: $prepMinutes,
            difficulty: 'medio',
            estimatedCostTier: 'medio',
            vibeTags: array_values(array_filter([mb_strtolower($category, 'UTF-8'), 'importada'])),
            ingredients: $ingredients,
            instructions: $instructions,
            language: $language,
        );
    }

    private function normalizeLanguage(mixed $raw): string
    {
        if (is_array($raw)) {
            $raw = $raw[0] ?? 'pt-BR';
        }
        $clean = strtolower(trim((string) $raw));
        if ($clean === '' || str_starts_with($clean, 'pt')) {
            return 'pt-BR';
        }
        if (str_starts_with($clean, 'en')) {
            return 'en';
        }
        if (str_starts_with($clean, 'es')) {
            return 'es';
        }

        return substr($clean, 0, 10);
    }

    private function extractCategory(mixed $raw): string
    {
        if (is_array($raw)) {
            $raw = $raw[0] ?? 'Geral';
        }

        return trim((string) $raw) ?: 'Geral';
    }

    private function parseYield(mixed $raw): array
    {
        if (is_array($raw)) {
            $raw = $raw[0] ?? '1 porção';
        }
        $str = trim((string) $raw);
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(.*)/', $str, $m)) {
            $qty = max(1.0, (float) str_replace(',', '.', $m[1]));
            $unit = trim($m[2]) ?: 'porções';

            return [$qty, $unit];
        }

        return [1.0, 'porções'];
    }

    private function parseIsoDuration(string $iso): int
    {
        if ($iso === '') {
            return 30;
        }
        $minutes = 0;
        if (preg_match('/(\d+)H/i', $iso, $h)) {
            $minutes += ((int) $h[1]) * 60;
        }
        if (preg_match('/(\d+)M/i', $iso, $m)) {
            $minutes += (int) $m[1];
        }

        return $minutes > 0 ? $minutes : 30;
    }

    private function parseIngredients(mixed $rawList): array
    {
        if (!is_array($rawList)) {
            return [];
        }

        $items = [];
        foreach ($rawList as $line) {
            $clean = trim(html_entity_decode(strip_tags((string) $line), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($clean === '') {
                continue;
            }

            $parts = preg_split('/\s+de\s+/i', $clean, 2);
            $name = count($parts) === 2 ? trim($parts[1]) : trim(preg_replace('/^\d+(?:[.,\/]\d+)?\s*/', '', $clean) ?? $clean);
            if ($name === '') {
                $name = $clean;
            }

            $lower = mb_strtolower($clean, 'UTF-8');
            $targetBase = (preg_match('/\b(ml|litro|litros|leite|agua|água|oleo|óleo)\b/u', $lower) && !str_contains($lower, 'condensado'))
                ? 'ml'
                : ((preg_match('/\b(ovo|ovos|un)\b/u', $lower) && !preg_match('/\b(g|kg|xicara|xícara)\b/u', $lower)) ? 'un' : 'g');

            $parsed = $this->measureConverter->parseInformalMeasure($clean, $name, $targetBase);
            if ($parsed !== null) {
                $items[] = [
                    'name' => Str::ucfirst($name),
                    'quantity' => $parsed['base_quantity'],
                    'unit' => $parsed['base_unit'],
                    'display_quantity' => $parsed['display_unit'] !== $parsed['base_unit'] ? $parsed['display_quantity'] : null,
                    'display_unit' => $parsed['display_unit'] !== $parsed['base_unit'] ? $parsed['display_unit'] : null,
                ];
            } else {
                $items[] = [
                    'name' => Str::ucfirst($name),
                    'quantity' => 1.0,
                    'unit' => 'un',
                    'display_quantity' => null,
                    'display_unit' => null,
                ];
            }
        }

        return $items;
    }

    private function parseInstructions(mixed $raw): string
    {
        if (is_string($raw)) {
            return trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        if (!is_array($raw)) {
            return '';
        }

        $steps = [];
        foreach ($raw as $idx => $step) {
            $text = is_string($step) ? $step : ($step['text'] ?? '');
            $clean = trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($clean !== '') {
                $steps[] = ($idx + 1) . '. ' . $clean;
            }
        }

        return implode("\n", $steps);
    }
}
