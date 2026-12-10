<?php

namespace App\Services\CatalogSources;

use App\Services\CulinaryMeasureConverter;
use Illuminate\Support\Str;
use RuntimeException;

class CooklangSource implements RecipeSourceInterface
{
    public function __construct(
        protected CulinaryMeasureConverter $measureConverter
    ) {}

    public function getName(): string
    {
        return 'cooklang';
    }

    public function fetch(array $options = []): iterable
    {
        $path = (string) ($options['path'] ?? '');
        if ($path === '' || (!is_file($path) && !is_dir($path))) {
            throw new RuntimeException("Caminho Cooklang não encontrado: {$path}");
        }

        $files = is_file($path)
            ? [$path]
            : (glob(rtrim($path, '/') . '/*.cook') ?: []);

        $recipes = [];
        foreach ($files as $file) {
            $parsed = $this->parseCookFile($file);
            if ($parsed !== null) {
                $recipes[] = $parsed;
            }
        }

        return $recipes;
    }

    public function parseCookFile(string $filePath): ?CatalogRecipeData
    {
        $content = file_get_contents($filePath);
        if ($content === false || trim($content) === '') {
            return null;
        }

        return $this->parseCookContent($content, pathinfo($filePath, PATHINFO_FILENAME));
    }

    public function parseCookContent(string $content, string $fallbackName = 'receita-cooklang'): ?CatalogRecipeData
    {
        $metadata = [];
        $instructionLines = [];
        $ingredientsMap = [];

        foreach (preg_split('/\r?\n/', $content) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            // Metadata: >> key: value
            if (preg_match('/^>>\s*([^:]+):\s*(.+)$/', $trimmed, $m)) {
                $key = mb_strtolower(trim($m[1]), 'UTF-8');
                $metadata[$key] = trim($m[2]);
                continue;
            }

            // Ignore Cooklang comments (-- ...)
            if (str_starts_with($trimmed, '--')) {
                continue;
            }

            // Extract @ingredient name{qty%unit} or single-word @ingredient
            $cleanLine = preg_replace_callback(
                '/@([^{@\n~#]+?)\{([^}]*)\}|@([^\s.,;:!?()@~#{}]+)/u',
                function ($match) use (&$ingredientsMap) {
                    $name = trim($match[1] !== '' ? $match[1] : ($match[3] ?? ''));
                    $spec = isset($match[2]) ? trim($match[2]) : '';

                    $this->collectIngredient($ingredientsMap, $name, $spec);

                    if ($spec !== '') {
                        $humanSpec = str_replace('%', ' ', $spec);

                        return "{$name} ({$humanSpec})";
                    }

                    return $name;
                },
                $trimmed
            ) ?? $trimmed;

            // Remove Cooklang cookware (#panela{}) and timer (~{20%minutes}) markers cleanly
            $cleanLine = preg_replace('/#([^{#\n]+?)(?:\{[^}]*\})?/', '$1', $cleanLine) ?? $cleanLine;
            $cleanLine = preg_replace('/~(?:[^{~\n]*)\{([^}]*)\}/', '$1', $cleanLine) ?? $cleanLine;
            $cleanLine = str_replace('%', ' ', $cleanLine);

            $instructionLines[] = trim($cleanLine);
        }

        if (empty($ingredientsMap)) {
            return null;
        }

        $title = $metadata['title'] ?? $metadata['titulo'] ?? Str::title(str_replace(['-', '_'], ' ', $fallbackName));
        $slug = Str::slug($metadata['slug'] ?? $title);

        [$yieldQty, $yieldUnit] = $this->parseYield($metadata['servings'] ?? $metadata['yield'] ?? $metadata['rendimento'] ?? '1 porção');
        $prepMinutes = $this->parseMinutes($metadata['prep time'] ?? $metadata['time'] ?? $metadata['tempo'] ?? '30');

        $rawTags = $metadata['tags'] ?? $metadata['vibe'] ?? '';
        $vibeTags = array_values(array_filter(array_map('trim', explode(',', $rawTags))));

        return new CatalogRecipeData(
            slug: $slug,
            source: $this->getName(),
            sourceId: $slug,
            sourceUrl: $metadata['source'] ?? null,
            license: $metadata['license'] ?? 'MIT',
            title: $title,
            description: $metadata['description'] ?? null,
            category: $metadata['category'] ?? $metadata['categoria'] ?? 'Confeitaria',
            yieldQuantity: $yieldQty,
            yieldUnit: $yieldUnit,
            prepTimeMinutes: $prepMinutes,
            difficulty: $metadata['difficulty'] ?? 'facil',
            estimatedCostTier: $metadata['cost'] ?? 'medio',
            vibeTags: $vibeTags,
            ingredients: array_values($ingredientsMap),
            instructions: implode("\n", $instructionLines),
            language: (string) ($metadata['language'] ?? $metadata['idioma'] ?? 'pt-BR'),
        );
    }

    private function collectIngredient(array &$map, string $name, string $spec): void
    {
        $qtyRaw = 1.0;
        $rawUnit = '';

        if ($spec !== '') {
            $parts = explode('%', $spec, 2);
            $numStr = str_replace(',', '.', trim($parts[0]));
            if (preg_match('/^(\d+)\s*\/\s*(\d+)$/', $numStr, $fm) && (float) $fm[2] > 0) {
                $qtyRaw = (float) $fm[1] / (float) $fm[2];
            } elseif (is_numeric($numStr)) {
                $qtyRaw = max(0.01, (float) $numStr);
            }
            $rawUnit = isset($parts[1]) ? trim($parts[1]) : '';
        }

        $normalizedUnit = $rawUnit !== '' ? $this->measureConverter->normalizeUnit($rawUnit) : 'un';
        $targetBase = $this->inferBaseUnit($normalizedUnit);
        $converted = $this->measureConverter->toBaseUnit($qtyRaw, $normalizedUnit, $name, $targetBase);

        $displayQty = $converted['display_unit'] !== $converted['base_unit'] ? $converted['display_quantity'] : null;
        $displayUnit = $converted['display_unit'] !== $converted['base_unit'] ? $converted['display_unit'] : null;

        if ($displayQty === null) {
            $eq = $this->measureConverter->toHouseholdEquivalent($converted['base_quantity'], $converted['base_unit'], $name);
            if ($eq !== null) {
                $displayQty = $eq['quantity'];
                $displayUnit = $eq['unit'];
            }
        }

        $key = mb_strtolower($name, 'UTF-8');
        if (isset($map[$key])) {
            $map[$key]['quantity'] = round($map[$key]['quantity'] + $converted['base_quantity'], 4);
        } else {
            $map[$key] = [
                'name' => $name,
                'quantity' => $converted['base_quantity'],
                'unit' => $converted['base_unit'],
                'display_quantity' => $displayQty,
                'display_unit' => $displayUnit,
            ];
        }
    }

    private function inferBaseUnit(string $normalizedUnit): string
    {
        if (in_array($normalizedUnit, ['ml', 'l'], true)) {
            return 'ml';
        }
        if ($normalizedUnit === 'un') {
            return 'un';
        }

        return 'g';
    }

    private function parseYield(string $raw): array
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(.*)/', trim($raw), $m)) {
            $qty = max(1.0, (float) str_replace(',', '.', $m[1]));
            $unit = trim($m[2]) ?: 'porções';

            return [$qty, $unit];
        }

        return [1.0, 'porções'];
    }

    private function parseMinutes(string $raw): int
    {
        if (preg_match('/(\d+)\s*h/i', $raw, $m)) {
            $mins = ((int) $m[1]) * 60;
            if (preg_match('/(\d+)\s*m/i', $raw, $mm)) {
                $mins += (int) $mm[1];
            }

            return $mins;
        }
        if (preg_match('/(\d+)/', $raw, $m)) {
            return (int) $m[1];
        }

        return 30;
    }
}
