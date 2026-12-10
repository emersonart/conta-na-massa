<?php

namespace App\Services\CatalogSources;

use App\Services\CulinaryMeasureConverter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class WikilivrosSource implements RecipeSourceInterface
{
    private const API_URL = 'https://pt.wikibooks.org/w/api.php';
    private const USER_AGENT = 'ContaNaMassa/1.0 (OpenSource Recipe Sync)';

    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    public function getName(): string
    {
        return 'wikilivros';
    }

    public function fetch(array $options = []): iterable
    {
        $category = trim((string) ($options['category'] ?? 'Bolos'));
        $limit = min(50, max(1, (int) ($options['limit'] ?? 20)));

        $cmTitle = str_starts_with($category, 'Categoria:')
            ? $category
            : "Categoria:Livro_de_receitas/{$category}";

        $listResponse = Http::timeout(15)
            ->withUserAgent(self::USER_AGENT)
            ->get(self::API_URL, [
                'action' => 'query',
                'list' => 'categorymembers',
                'cmtitle' => $cmTitle,
                'cmlimit' => $limit,
                'cmnamespace' => 0,
                'format' => 'json',
            ]);

        if (!$listResponse->successful()) {
            throw new RuntimeException("Falha ao consultar Wikilivros (HTTP {$listResponse->status()}).");
        }

        $members = $listResponse->json('query.categorymembers', []);
        if (!is_array($members) || empty($members)) {
            return [];
        }

        $pageIds = array_values(array_filter(array_column($members, 'pageid')));
        if (empty($pageIds)) {
            return [];
        }

        $pagesResponse = Http::timeout(15)
            ->withUserAgent(self::USER_AGENT)
            ->get(self::API_URL, [
                'action' => 'query',
                'prop' => 'revisions',
                'rvprop' => 'content',
                'rvslots' => 'main',
                'pageids' => implode('|', $pageIds),
                'format' => 'json',
            ]);

        if (!$pagesResponse->successful()) {
            throw new RuntimeException("Falha ao obter conteúdo das páginas do Wikilivros (HTTP {$pagesResponse->status()}).");
        }

        $pages = $pagesResponse->json('query.pages', []);
        $results = [];

        foreach ($pages as $page) {
            if (!is_array($page) || empty($page['title'])) {
                continue;
            }

            $wikitext = $page['revisions'][0]['slots']['main']['*']
                ?? $page['revisions'][0]['*']
                ?? '';

            if (!is_string($wikitext) || trim($wikitext) === '') {
                continue;
            }

            $dto = $this->parseWikitext(
                (string) $page['pageid'],
                (string) $page['title'],
                $wikitext,
                str_replace(['Categoria:Livro_de_receitas/', 'Categoria:'], '', $cmTitle)
            );

            if ($dto !== null) {
                $results[] = $dto;
            }
        }

        return $results;
    }

    public function parseWikitext(string $pageId, string $rawTitle, string $wikitext, string $category): ?CatalogRecipeData
    {
        $cleanTitle = trim(preg_replace('/^Livro de receitas\//i', '', $rawTitle) ?? $rawTitle);
        $ingredientsText = $this->extractSection($wikitext, ['Ingredientes']);
        $instructionsText = $this->extractSection($wikitext, ['Modo de preparo', 'Preparo', 'Instruções', 'Modo de fazer']);

        $ingredients = $this->parseIngredientLines($ingredientsText);
        if (empty($ingredients)) {
            return null;
        }

        $instructions = $this->cleanWikitext($instructionsText);
        if ($instructions === '') {
            $instructions = 'Consulte o passo a passo completo na fonte original.';
        }

        $sourceUrl = 'https://pt.wikibooks.org/wiki/' . str_replace('%2F', '/', rawurlencode(str_replace(' ', '_', $rawTitle)));

        return new CatalogRecipeData(
            slug: Str::slug($cleanTitle),
            source: $this->getName(),
            sourceId: $pageId,
            sourceUrl: $sourceUrl,
            license: 'CC BY-SA 4.0',
            title: $cleanTitle,
            description: "Receita importada do Wikilivros ({$category}).",
            category: $category ?: 'Geral',
            yieldQuantity: 1.0,
            yieldUnit: 'porções',
            prepTimeMinutes: 40,
            difficulty: 'medio',
            estimatedCostTier: 'medio',
            vibeTags: ['wikilivros', mb_strtolower($category, 'UTF-8')],
            ingredients: $ingredients,
            instructions: $instructions,
        );
    }

    private function extractSection(string $wikitext, array $sectionNames): string
    {
        $escaped = array_map(fn ($s) => preg_quote($s, '/'), $sectionNames);
        $pattern = '/^={2,3}\s*(?:' . implode('|', $escaped) . ')\s*={2,3}\s*$(.*?)(?=^={2,3}[^=]+={2,3}\s*$|\z)/imsu';

        if (preg_match($pattern, $wikitext, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function parseIngredientLines(string $section): array
    {
        $ingredients = [];

        foreach (preg_split('/\r?\n/', $section) ?: [] as $line) {
            $clean = $this->cleanWikitext(ltrim(trim($line), '*#- '));
            if ($clean === '') {
                continue;
            }

            $parsed = $this->parseIngredientLine($clean);
            if ($parsed !== null) {
                $ingredients[] = $parsed;
            }
        }

        return $ingredients;
    }

    private function parseIngredientLine(string $line): ?array
    {
        $parts = preg_split('/\s+de\s+/i', $line, 2);
        $ingredientName = count($parts) === 2 ? trim($parts[1]) : $line;
        $ingredientName = trim(preg_replace('/^\d+(?:[.,\/]\d+)?\s*/', '', $ingredientName) ?? $ingredientName);

        if ($ingredientName === '') {
            $ingredientName = $line;
        }

        $targetBase = $this->inferBaseUnitFromLine($line);
        $parsedMeasure = $this->measureConverter->parseInformalMeasure($line, $ingredientName, $targetBase);

        if ($parsedMeasure !== null) {
            $displayQty = $parsedMeasure['display_unit'] !== $parsedMeasure['base_unit']
                ? $parsedMeasure['display_quantity']
                : null;
            $displayUnit = $parsedMeasure['display_unit'] !== $parsedMeasure['base_unit']
                ? $parsedMeasure['display_unit']
                : null;

            return [
                'name' => Str::ucfirst($ingredientName),
                'quantity' => $parsedMeasure['base_quantity'],
                'unit' => $parsedMeasure['base_unit'],
                'display_quantity' => $displayQty,
                'display_unit' => $displayUnit,
            ];
        }

        return [
            'name' => Str::ucfirst($ingredientName),
            'quantity' => 1.0,
            'unit' => 'un',
            'display_quantity' => null,
            'display_unit' => null,
        ];
    }

    private function inferBaseUnitFromLine(string $line): string
    {
        $lower = mb_strtolower($line, 'UTF-8');
        if (preg_match('/\b(ml|litro|litros|leite|agua|água|oleo|óleo|suco|azeite)\b/u', $lower)
            && !str_contains($lower, 'condensado')
            && !str_contains($lower, 'em po')
            && !str_contains($lower, 'em pó')
            && !str_contains($lower, 'creme de leite')) {
            return 'ml';
        }
        if (preg_match('/\b(ovo|ovos|unidade|unidades)\b/u', $lower) && !preg_match('/\b(g|kg|xicara|xícara)\b/u', $lower)) {
            return 'un';
        }

        return 'g';
    }

    private function cleanWikitext(string $text): string
    {
        // [[Target|Label]] -> Label, [[Target]] -> Target
        $clean = preg_replace('/\[\[[^|\]]+\|([^\]]+)\]\]/', '$1', $text) ?? $text;
        $clean = preg_replace('/\[\[([^\]]+)\]\]/', '$1', $clean) ?? $clean;
        // Bold / italic quotes
        $clean = str_replace(["'''", "''"], '', $clean);
        // Templates {{...}}
        $clean = preg_replace('/\{\{[^}]+\}\}/', '', $clean) ?? $clean;
        // HTML tags
        $clean = strip_tags($clean);

        return trim(preg_replace('/[ \t]+/', ' ', $clean) ?? $clean);
    }
}
