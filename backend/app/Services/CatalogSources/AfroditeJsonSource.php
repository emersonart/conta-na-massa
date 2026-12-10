<?php

namespace App\Services\CatalogSources;

use App\Services\CulinaryMeasureConverter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AfroditeJsonSource implements RecipeSourceInterface
{
    public const DEFAULT_URL = 'https://raw.githubusercontent.com/adrianosferreira/afrodite.json/master/afrodite.json';

    private const DEFAULT_KEYWORDS = [
        'bolo', 'brigadeiro', 'brownie', 'torta', 'pao', 'pudim', 'cookie',
        'coxinha', 'empada', 'mousse', 'doce', 'quiche', 'esfiha', 'sonho',
        'pave', 'trufa', 'beijinho', 'palha', 'cupcake', 'rocambole',
    ];

    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    public function getName(): string
    {
        return 'afrodite_json';
    }

    public function fetch(array $options = []): iterable
    {
        $url = (string) ($options['url']
            ?? config('services.recipe_catalog.afrodite_url')
            ?? self::DEFAULT_URL);

        $validatedUrl = SafeUrlValidator::validate($url);
        $limit = min(200, max(1, (int) ($options['limit'] ?? 30)));
        $keywords = $this->resolveFilterKeywords($options['filter'] ?? null);

        $response = Http::timeout(30)
            ->acceptJson()
            ->withUserAgent('ContaNaMassa/1.0 (OpenSource Recipe Sync)')
            ->get($validatedUrl);

        if (!$response->successful()) {
            throw new RuntimeException("Falha ao baixar dataset Afrodite.json (HTTP {$response->status()}).");
        }

        $items = $response->json();
        if (!is_array($items)) {
            throw new RuntimeException('Resposta do Afrodite.json não contém um array JSON válido.');
        }

        $results = [];
        $seenSlugs = [];

        foreach ($items as $raw) {
            if (count($results) >= $limit) {
                break;
            }
            if (!is_array($raw) || empty($raw['nome']) || empty($raw['secao'])) {
                continue;
            }

            $title = trim((string) $raw['nome']);
            if (!$this->matchesKeywords($title, $keywords)) {
                continue;
            }

            $dto = $this->mapItem($raw, $title);
            if ($dto === null || isset($seenSlugs[$dto->slug])) {
                continue;
            }

            $seenSlugs[$dto->slug] = true;
            $results[] = $dto;
        }

        return $results;
    }

    private function mapItem(array $raw, string $title): ?CatalogRecipeData
    {
        $ingredientLines = [];
        $instructionLines = [];

        foreach ($raw['secao'] ?? [] as $section) {
            if (!is_array($section)) {
                continue;
            }

            $sectionName = $this->normalizeText((string) ($section['nome'] ?? ''));
            $content = array_values(array_filter(array_map(
                fn ($line) => trim(str_replace(["\u{00A0}", '&nbsp;'], ' ', (string) $line)),
                $section['conteudo'] ?? []
            ), fn ($line) => $line !== ''));

            if (str_contains($sectionName, 'ingrediente')) {
                $ingredientLines = array_merge($ingredientLines, $content);
            } elseif (str_contains($sectionName, 'preparo') || str_contains($sectionName, 'modo')) {
                $instructionLines = array_merge($instructionLines, $content);
            }
        }

        $ingredients = $this->parseIngredients($ingredientLines);
        if (empty($ingredients)) {
            return null;
        }

        $category = $this->inferCategory($title);
        $sourceId = isset($raw['_id']['$oid']) ? (string) $raw['_id']['$oid'] : Str::slug($title);

        $vibeTags = ['afrodite', mb_strtolower($category, 'UTF-8')];
        if (count($ingredients) <= 6) {
            $vibeTags[] = 'fácil';
        }

        $instructions = !empty($instructionLines)
            ? implode("\n", $instructionLines)
            : 'Consulte o modo de preparo na fonte original.';

        return new CatalogRecipeData(
            slug: Str::slug($title),
            source: $this->getName(),
            sourceId: $sourceId,
            sourceUrl: 'https://github.com/adrianosferreira/afrodite.json',
            license: 'Community Dataset (GitHub)',
            title: $title,
            description: "Receita em português importada da base comunitária Afrodite.json ({$category}).",
            category: $category,
            yieldQuantity: 1.0,
            yieldUnit: 'porções',
            prepTimeMinutes: 40,
            difficulty: count($ingredients) <= 6 ? 'facil' : 'medio',
            estimatedCostTier: 'medio',
            vibeTags: $vibeTags,
            ingredients: $ingredients,
            instructions: $instructions,
            language: 'pt-BR',
        );
    }

    private function parseIngredients(array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $clean = trim(rtrim($line, " \t\n\r\0\x0B.;,-"));
            if ($clean === '') {
                continue;
            }

            $parts = preg_split('/\s+de\s+/i', $clean, 2);
            $name = count($parts) === 2 && trim($parts[1]) !== ''
                ? trim($parts[1])
                : trim(preg_replace('/^\d+(?:[.,\/]\d+)?\s*/', '', $clean) ?? $clean);

            if ($name === '') {
                $name = $clean;
            }

            $lower = mb_strtolower($clean, 'UTF-8');
            $targetBase = (preg_match('/\b(ml|litro|litros|leite|agua|água|oleo|óleo|suco|azeite)\b/u', $lower)
                && !str_contains($lower, 'condensado')
                && !str_contains($lower, 'creme de leite'))
                ? 'ml'
                : ((preg_match('/\b(ovo|ovos|unidade|unidades)\b/u', $lower) && !preg_match('/\b(g|kg|xicara|xícara)\b/u', $lower))
                    ? 'un'
                    : 'g');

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

    private function resolveFilterKeywords(mixed $rawFilter): array
    {
        if (is_string($rawFilter)) {
            $trimmed = strtolower(trim($rawFilter));
            if ($trimmed === 'all' || $trimmed === '*') {
                return [];
            }
            if ($trimmed !== '') {
                return array_values(array_filter(array_map(
                    fn ($kw) => $this->normalizeText($kw),
                    explode(',', $rawFilter)
                )));
            }
        }

        return self::DEFAULT_KEYWORDS;
    }

    private function matchesKeywords(string $title, array $keywords): bool
    {
        if (empty($keywords)) {
            return true;
        }

        $normalized = $this->normalizeText($title);
        foreach ($keywords as $kw) {
            if (str_contains($normalized, $kw)) {
                return true;
            }
        }

        return false;
    }

    private function inferCategory(string $title): string
    {
        $norm = $this->normalizeText($title);

        return match (true) {
            str_contains($norm, 'bolo') || str_contains($norm, 'cupcake') || str_contains($norm, 'rocambole') => 'Bolos Caseiros',
            str_contains($norm, 'brigadeiro') || str_contains($norm, 'beijinho') || str_contains($norm, 'trufa') => 'Doces de Festa',
            str_contains($norm, 'pao') || str_contains($norm, 'sonho') => 'Panificação',
            str_contains($norm, 'coxinha') || str_contains($norm, 'empada') || str_contains($norm, 'quiche') || str_contains($norm, 'esfiha') => 'Salgados',
            str_contains($norm, 'pudim') || str_contains($norm, 'mousse') || str_contains($norm, 'pave') || str_contains($norm, 'torta') => 'Sobremesas',
            default => 'Confeitaria',
        };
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
