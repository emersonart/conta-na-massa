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
            : "Categoria:{$category}";

        $listResponse = Http::timeout(15)
            ->withUserAgent(self::USER_AGENT)
            ->get(self::API_URL, [
                'action' => 'query',
                'list' => 'categorymembers',
                'cmtitle' => $cmTitle,
                'cmlimit' => min(50, $limit + 5), // Fetch slightly extra to skip category index pages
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

        $cleanCategory = str_replace('Categoria:', '', $cmTitle);
        $filteredMembers = array_values(array_filter($members, function ($member) use ($cleanCategory) {
            $title = (string) ($member['title'] ?? '');
            if ($title === '') {
                return false;
            }
            // Skip category index pages like "Livro de receitas/Bolos"
            return mb_strtolower($title, 'UTF-8') !== mb_strtolower("Livro de receitas/{$cleanCategory}", 'UTF-8');
        }));

        $pageIds = array_slice(array_values(array_filter(array_column($filteredMembers, 'pageid'))), 0, $limit);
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
                $cleanCategory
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

        // If the page has multiple variations (e.g. "== Bolo areia - 1 ==", "== Bolo areia - 2 =="),
        // isolate the first variation block so ingredients don't mix across variants.
        $scopedWikitext = $this->isolateFirstVariantIfPresent($wikitext);

        $ingredientsText = $this->extractSection($scopedWikitext, ['Ingredientes']);
        $instructionsText = $this->extractSection($scopedWikitext, ['Modo de preparo', 'Preparo', 'Instruções', 'Modo de fazer']);

        // Handle combined Wikilivros format: ==='''Ingredientes e Preparo:'''=== with * bullets and :'''Preparo:''' # steps
        if ($ingredientsText === '') {
            $combined = $this->extractSection($scopedWikitext, ["Ingredientes e Preparo:?", "Ingredientes e Modo de Preparo:?"]);
            if ($combined !== '') {
                [$ingredientsText, $combinedInstructions] = $this->splitCombinedSection($combined);
                if ($instructionsText === '') {
                    $instructionsText = $combinedInstructions;
                }
            }
        }

        // Last resort fallback: collect bulleted ingredient lines before "Preparo"
        if ($ingredientsText === '' && preg_match('/^(\*[^\n]+(?:\n\*[^\n]+)*)/m', $scopedWikitext, $m)) {
            $ingredientsText = $m[1];
        }

        $ingredients = $this->parseIngredientLines($ingredientsText);
        if (empty($ingredients)) {
            return null;
        }

        $instructions = $this->cleanInstructions($instructionsText);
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
            vibeTags: array_values(array_unique(['wikilivros', mb_strtolower($category, 'UTF-8')])),
            ingredients: $ingredients,
            instructions: $instructions,
            language: 'pt-BR',
        );
    }

    private function isolateFirstVariantIfPresent(string $wikitext): string
    {
        if (preg_match('/^==[^=].*?-\s*1\s*==\s*$(.*?)(?=^==[^=].*?-\s*2\s*==|\z)/msu', $wikitext, $m)) {
            return $m[1];
        }

        return $wikitext;
    }

    private function extractSection(string $wikitext, array $sectionPatterns): string
    {
        $joined = implode('|', $sectionPatterns);
        $pattern = "/^={2,4}\\s*(?:''')?(?:{$joined})(?:''')?\\s*={2,4}\\s*$(.*?)(?=^={2,4}[^=]+={2,4}\\s*$|\\z)/imsu";

        if (preg_match($pattern, $wikitext, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function splitCombinedSection(string $combined): array
    {
        if (preg_match("/^:?(?:''')?\\s*(?:Modo de )?Preparo\\s*:?(?:''')?\\s*$/im", $combined, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            $ingPart = trim(substr($combined, 0, $pos));
            $instPart = trim(substr($combined, $pos + strlen($m[0][0])));

            return [$ingPart, $instPart];
        }

        return [$combined, ''];
    }

    private function parseIngredientLines(string $section): array
    {
        $ingredients = [];

        foreach (preg_split('/\r?\n/', $section) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, ':')) {
                continue;
            }
            if (!str_starts_with($trimmed, '*') && !str_starts_with($trimmed, '-')) {
                continue;
            }

            $clean = $this->cleanWikitext(ltrim($trimmed, '*- '));
            $clean = trim(rtrim($clean, " \t\n\r\0\x0B.;,-"));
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
        $ingredientName = $this->extractIngredientName($line);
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

    private function extractIngredientName(string $line): string
    {
        // Split after "... de <ingredient>" when measure is followed by "de"
        $parts = preg_split('/\s+de\s+/i', $line, 2);
        if (count($parts) === 2 && trim($parts[1]) !== '') {
            return trim(rtrim($parts[1], " \t\n\r\0\x0B.;,-"));
        }

        $stripped = preg_replace('/^\d+(?:[.,\/]\d+)?\s*/', '', $line) ?? $line;

        return trim(rtrim($stripped, " \t\n\r\0\x0B.;,-")) ?: $line;
    }

    private function inferBaseUnitFromLine(string $line): string
    {
        $lower = mb_strtolower($line, 'UTF-8');
        if (preg_match('/\b(ml|litro|litros|leite|agua|água|oleo|óleo|suco|azeite|calice|cálice)\b/u', $lower)
            && !str_contains($lower, 'condensado')
            && !str_contains($lower, 'em po')
            && !str_contains($lower, 'em pó')
            && !str_contains($lower, 'creme de leite')) {
            return 'ml';
        }
        if (preg_match('/\b(ovo|ovos|unidade|unidades)\b/u', $lower) && !preg_match('/\b(g|kg|gramas|xicara|xícara)\b/u', $lower)) {
            return 'un';
        }

        return 'g';
    }

    private function cleanInstructions(string $text): string
    {
        $lines = [];
        $stepNum = 1;

        foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            // Stop before wiki navigation/category footers
            if (str_starts_with($trimmed, '{{') || str_starts_with($trimmed, '[[Categoria:')) {
                break;
            }

            $isOrdered = str_starts_with($trimmed, '#');
            $clean = $this->cleanWikitext(ltrim($trimmed, '#*-: '));
            if ($clean === '') {
                continue;
            }

            $lines[] = $isOrdered ? "{$stepNum}. {$clean}" : $clean;
            if ($isOrdered) {
                $stepNum++;
            }
        }

        return implode("\n", $lines);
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
