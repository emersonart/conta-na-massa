<?php

namespace App\Services;

class CulinaryMeasureConverter
{
    public const SUPPORTED_UNITS = [
        'g' => [
            'label' => 'Grama (g)',
            'singular' => 'g',
            'plural' => 'g',
            'short_label' => 'g',
            'bases' => ['g'],
            'is_base' => true,
        ],
        'kg' => [
            'label' => 'Quilograma (kg)',
            'singular' => 'kg',
            'plural' => 'kg',
            'short_label' => 'kg',
            'bases' => ['g'],
            'is_base' => false,
        ],
        'ml' => [
            'label' => 'Mililitro (ml)',
            'singular' => 'ml',
            'plural' => 'ml',
            'short_label' => 'ml',
            'bases' => ['ml'],
            'is_base' => true,
        ],
        'l' => [
            'label' => 'Litro (L)',
            'singular' => 'L',
            'plural' => 'L',
            'short_label' => 'L',
            'bases' => ['ml'],
            'is_base' => false,
        ],
        'un' => [
            'label' => 'Unidade (un)',
            'singular' => 'un',
            'plural' => 'un',
            'short_label' => 'un',
            'bases' => ['un', 'g'],
            'is_base' => true,
        ],
        'xicara' => [
            'label' => 'Xícara (chá)',
            'singular' => 'xícara',
            'plural' => 'xícaras',
            'short_label' => 'xíc.',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'colher_sopa' => [
            'label' => 'Colher de sopa',
            'singular' => 'col. sopa',
            'plural' => 'col. sopa',
            'short_label' => 'col. sopa',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'colher_sobremesa' => [
            'label' => 'Colher de sobremesa',
            'singular' => 'col. sobremesa',
            'plural' => 'col. sobremesa',
            'short_label' => 'col. sobrem.',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'colher_cha' => [
            'label' => 'Colher de chá',
            'singular' => 'col. chá',
            'plural' => 'col. chá',
            'short_label' => 'col. chá',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'copo_americano' => [
            'label' => 'Copo americano',
            'singular' => 'copo americano',
            'plural' => 'copos americanos',
            'short_label' => 'copo amer.',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'lata' => [
            'label' => 'Lata',
            'singular' => 'lata',
            'plural' => 'latas',
            'short_label' => 'lata',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'caixa' => [
            'label' => 'Caixa / Caixinha',
            'singular' => 'caixa',
            'plural' => 'caixas',
            'short_label' => 'cx',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'pacote' => [
            'label' => 'Pacote',
            'singular' => 'pacote',
            'plural' => 'pacotes',
            'short_label' => 'pct',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'tablete' => [
            'label' => 'Tablete',
            'singular' => 'tablete',
            'plural' => 'tabletes',
            'short_label' => 'tab.',
            'bases' => ['g'],
            'is_base' => false,
        ],
        'pitada' => [
            'label' => 'Pitada',
            'singular' => 'pitada',
            'plural' => 'pitadas',
            'short_label' => 'pitada',
            'bases' => ['g'],
            'is_base' => false,
        ],
        'oz' => [
            'label' => 'Onça (oz)',
            'singular' => 'oz',
            'plural' => 'oz',
            'short_label' => 'oz',
            'bases' => ['g', 'ml'],
            'is_base' => false,
        ],
        'lb' => [
            'label' => 'Libra (lb)',
            'singular' => 'lb',
            'plural' => 'lb',
            'short_label' => 'lb',
            'bases' => ['g'],
            'is_base' => false,
        ],
    ];

    /**
     * Ordered list of ingredient density rules (specific keywords first).
     * Each entry specifies weights in grams (and optional ml overrides).
     */
    private const DENSITY_RULES = [
        [
            'keywords' => ['acucar de confeiteiro', 'glacucar', 'impalpavel'],
            'g' => ['xicara' => 140.0, 'colher_sopa' => 10.0, 'colher_sobremesa' => 7.0, 'colher_cha' => 3.0, 'copo_americano' => 110.0],
        ],
        [
            'keywords' => ['acucar mascavo', 'demerara'],
            'g' => ['xicara' => 160.0, 'colher_sopa' => 13.0, 'colher_sobremesa' => 9.0, 'colher_cha' => 4.0, 'copo_americano' => 130.0],
        ],
        [
            'keywords' => ['acucar', 'sugar'],
            'g' => ['xicara' => 180.0, 'colher_sopa' => 15.0, 'colher_sobremesa' => 10.0, 'colher_cha' => 5.0, 'copo_americano' => 145.0],
        ],
        [
            'keywords' => ['farinha', 'flour', 'amido', 'maisena', 'maizena'],
            'g' => ['xicara' => 120.0, 'colher_sopa' => 10.0, 'colher_sobremesa' => 7.0, 'colher_cha' => 3.0, 'copo_americano' => 95.0],
        ],
        [
            'keywords' => ['cacau', 'cocoa', 'chocolate em po', 'achocolatado', 'nescau', 'toddy'],
            'g' => ['xicara' => 100.0, 'colher_sopa' => 8.0, 'colher_sobremesa' => 6.0, 'colher_cha' => 3.0, 'copo_americano' => 80.0],
        ],
        [
            'keywords' => ['leite em po', 'ninho'],
            'g' => ['xicara' => 100.0, 'colher_sopa' => 10.0, 'colher_sobremesa' => 7.0, 'colher_cha' => 3.0, 'copo_americano' => 80.0, 'lata' => 380.0, 'pacote' => 400.0],
        ],
        [
            'keywords' => ['leite condensado'],
            'g' => ['lata' => 395.0, 'caixa' => 395.0, 'xicara' => 310.0, 'colher_sopa' => 20.0, 'colher_sobremesa' => 14.0, 'colher_cha' => 7.0],
            'ml' => ['lata' => 300.0, 'caixa' => 300.0, 'xicara' => 240.0, 'colher_sopa' => 15.0, 'colher_cha' => 5.0],
            'preferred_container' => 'lata',
        ],
        [
            'keywords' => ['creme de leite'],
            'g' => ['caixa' => 200.0, 'lata' => 300.0, 'xicara' => 240.0, 'colher_sopa' => 15.0, 'colher_sobremesa' => 10.0, 'colher_cha' => 5.0],
            'ml' => ['caixa' => 200.0, 'lata' => 300.0, 'xicara' => 240.0, 'colher_sopa' => 15.0, 'colher_cha' => 5.0],
            'preferred_container' => 'caixa',
        ],
        [
            'keywords' => ['manteiga', 'margarina', 'butter'],
            'g' => ['xicara' => 200.0, 'colher_sopa' => 15.0, 'colher_sobremesa' => 10.0, 'colher_cha' => 5.0, 'tablete' => 200.0],
        ],
        [
            'keywords' => ['doce de leite', 'requeijao', 'cream cheese', 'nutella'],
            'g' => ['xicara' => 240.0, 'colher_sopa' => 20.0, 'colher_sobremesa' => 13.0, 'colher_cha' => 7.0],
        ],
        [
            'keywords' => ['oleo', 'azeite'],
            'g' => ['xicara' => 200.0, 'colher_sopa' => 14.0, 'colher_sobremesa' => 9.0, 'colher_cha' => 4.5, 'copo_americano' => 160.0],
            'ml' => ['xicara' => 220.0, 'colher_sopa' => 15.0, 'colher_sobremesa' => 10.0, 'colher_cha' => 5.0, 'copo_americano' => 175.0],
        ],
        [
            'keywords' => ['fermento biologico'],
            'g' => ['pacote' => 10.0, 'colher_sopa' => 10.0, 'colher_sobremesa' => 7.0, 'colher_cha' => 3.0],
            'preferred_container' => 'pacote',
        ],
        [
            'keywords' => ['fermento'],
            'g' => ['colher_sopa' => 12.0, 'colher_sobremesa' => 8.0, 'colher_cha' => 4.0, 'xicara' => 140.0],
        ],
        [
            'keywords' => ['sal', 'bicarbonato'],
            'g' => ['colher_sopa' => 18.0, 'colher_sobremesa' => 12.0, 'colher_cha' => 5.0, 'pitada' => 0.5],
        ],
        [
            'keywords' => ['coco ralado'],
            'g' => ['xicara' => 80.0, 'pacote' => 100.0, 'colher_sopa' => 7.0, 'colher_cha' => 2.5],
        ],
        [
            'keywords' => ['aveia'],
            'g' => ['xicara' => 100.0, 'colher_sopa' => 10.0, 'colher_cha' => 3.5],
        ],
        [
            'keywords' => ['fuba', 'polvilho', 'tapioca'],
            'g' => ['xicara' => 150.0, 'colher_sopa' => 12.0, 'colher_cha' => 4.0, 'copo_americano' => 120.0],
        ],
        [
            'keywords' => ['mel', 'glucose'],
            'g' => ['xicara' => 300.0, 'colher_sopa' => 20.0, 'colher_cha' => 7.0],
            'ml' => ['xicara' => 240.0, 'colher_sopa' => 15.0, 'colher_cha' => 5.0],
        ],
        [
            'keywords' => ['ovo'],
            'g' => ['un' => 50.0],
            'un' => ['un' => 1.0],
        ],
    ];

    private const FALLBACK_FACTORS = [
        'ml' => [
            'ml' => 1.0,
            'l' => 1000.0,
            'xicara' => 240.0,
            'copo_americano' => 190.0,
            'colher_sopa' => 15.0,
            'colher_sobremesa' => 10.0,
            'colher_cha' => 5.0,
            'lata' => 350.0,
            'caixa' => 1000.0,
            'pacote' => 200.0,
            'oz' => 29.57,
        ],
        'g' => [
            'g' => 1.0,
            'kg' => 1000.0,
            'xicara' => 150.0,
            'copo_americano' => 120.0,
            'colher_sopa' => 12.0,
            'colher_sobremesa' => 8.0,
            'colher_cha' => 4.0,
            'lata' => 395.0,
            'caixa' => 200.0,
            'pacote' => 100.0,
            'tablete' => 200.0,
            'pitada' => 0.5,
            'oz' => 28.35,
            'lb' => 453.6,
            'un' => 50.0,
        ],
        'un' => [
            'un' => 1.0,
        ],
    ];

    public function normalizeUnit(string $rawUnit): string
    {
        $clean = $this->normalizeText($rawUnit);
        $clean = str_replace(['(', ')', '.', '_', '-'], ' ', $clean);
        $clean = preg_replace('/\btipo\b/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', trim($clean)) ?? '';

        if ($clean === '') {
            return 'g';
        }

        return match (true) {
            in_array($clean, ['g', 'gr', 'grama', 'gramas'], true) => 'g',
            in_array($clean, ['kg', 'kilo', 'kilos', 'quilograma', 'quilogramas'], true) => 'kg',
            in_array($clean, ['ml', 'mililitro', 'mililitros'], true) => 'ml',
            in_array($clean, ['l', 'lt', 'litro', 'litros'], true) => 'l',
            in_array($clean, ['un', 'und', 'unidade', 'unidades', 'ovo', 'ovos', 'dente', 'dentes', 'folha', 'folhas', 'fatia', 'fatias'], true) => 'un',
            in_array($clean, ['xicara', 'xicaras', 'xicara cha', 'xicaras cha', 'xicara de cha', 'xicaras de cha', 'xic', 'cup', 'cups'], true) => 'xicara',
            in_array($clean, ['colher de sopa', 'colheres de sopa', 'col sopa', 'colher sopa', 'colheres sopa', 'cs', 'tbsp', 'tbs', 'tblsp', 'tablespoon', 'tablespoons'], true) => 'colher_sopa',
            in_array($clean, ['colher de sobremesa', 'colheres de sobremesa', 'col sobremesa', 'colher sobremesa', 'colheres sobremesa', 'col sobrem'], true) => 'colher_sobremesa',
            in_array($clean, ['colher de cha', 'colheres de cha', 'col cha', 'colher cha', 'colheres cha', 'cc', 'tsp', 'teaspoon', 'teaspoons'], true) => 'colher_cha',
            in_array($clean, ['copo americano', 'copos americanos', 'copos americano', 'copo americanos', 'copo', 'copos', 'copo amer'], true) => 'copo_americano',
            in_array($clean, ['lata', 'latas', 'latinha', 'latinhas', 'can', 'cans', 'tin', 'tins'], true) => 'lata',
            in_array($clean, ['caixa', 'caixas', 'caixinha', 'caixinhas', 'cx'], true) => 'caixa',
            in_array($clean, ['pacote', 'pacotes', 'pct', 'envelope', 'envelopes', 'sache', 'saches'], true) => 'pacote',
            in_array($clean, ['tablete', 'tabletes', 'barra', 'barras', 'tab'], true) => 'tablete',
            in_array($clean, ['pitada', 'pitadas', 'pinch', 'pinches'], true) => 'pitada',
            in_array($clean, ['oz', 'ounce', 'ounces'], true) => 'oz',
            in_array($clean, ['lb', 'lbs', 'pound', 'pounds'], true) => 'lb',
            default => array_key_exists(str_replace(' ', '_', $clean), self::SUPPORTED_UNITS)
                ? str_replace(' ', '_', $clean)
                : 'g',
        };
    }

    public function availableUnitsFor(string $baseUnit): array
    {
        $base = in_array($baseUnit, ['g', 'ml', 'un'], true) ? $baseUnit : 'g';
        $result = [];

        foreach (self::SUPPORTED_UNITS as $key => $meta) {
            if (in_array($base, $meta['bases'], true)) {
                $result[] = [
                    'value' => $key,
                    'label' => $meta['label'],
                    'short_label' => $meta['short_label'],
                    'is_base' => $key === $base,
                ];
            }
        }

        return $result;
    }

    public function toBaseUnit(float $quantity, string $measureUnit, string $ingredientName, string $targetBaseUnit): array
    {
        $targetBase = in_array($targetBaseUnit, ['g', 'ml', 'un'], true) ? $targetBaseUnit : 'g';
        $normalizedUnit = $this->normalizeUnit($measureUnit);

        if ($normalizedUnit === $targetBase) {
            return [
                'base_quantity' => round($quantity, 4),
                'base_unit' => $targetBase,
                'display_quantity' => round($quantity, 2),
                'display_unit' => $normalizedUnit,
                'is_approximate' => false,
            ];
        }

        // Exact metric conversions
        if ($targetBase === 'g' && $normalizedUnit === 'kg') {
            return [
                'base_quantity' => round($quantity * 1000.0, 4),
                'base_unit' => 'g',
                'display_quantity' => round($quantity, 2),
                'display_unit' => 'kg',
                'is_approximate' => false,
            ];
        }

        if ($targetBase === 'ml' && $normalizedUnit === 'l') {
            return [
                'base_quantity' => round($quantity * 1000.0, 4),
                'base_unit' => 'ml',
                'display_quantity' => round($quantity, 2),
                'display_unit' => 'l',
                'is_approximate' => false,
            ];
        }

        // Cross metric g <-> ml (e.g. milk/oil stored in g or ml)
        if ($targetBase === 'g' && $normalizedUnit === 'ml') {
            $factor = $this->isOilIngredient($ingredientName) ? 0.92 : 1.0;

            return [
                'base_quantity' => round($quantity * $factor, 4),
                'base_unit' => 'g',
                'display_quantity' => round($quantity, 2),
                'display_unit' => 'ml',
                'is_approximate' => true,
            ];
        }

        if ($targetBase === 'ml' && $normalizedUnit === 'g') {
            $factor = $this->isOilIngredient($ingredientName) ? (1.0 / 0.92) : 1.0;

            return [
                'base_quantity' => round($quantity * $factor, 4),
                'base_unit' => 'ml',
                'display_quantity' => round($quantity, 2),
                'display_unit' => 'g',
                'is_approximate' => true,
            ];
        }

        if ($targetBase === 'ml' && $normalizedUnit === 'kg') {
            return [
                'base_quantity' => round($quantity * 1000.0, 4),
                'base_unit' => 'ml',
                'display_quantity' => round($quantity, 2),
                'display_unit' => 'kg',
                'is_approximate' => true,
            ];
        }

        $factor = $this->resolveFactor($ingredientName, $targetBase, $normalizedUnit);

        return [
            'base_quantity' => round($quantity * $factor, 4),
            'base_unit' => $targetBase,
            'display_quantity' => round($quantity, 2),
            'display_unit' => $normalizedUnit,
            'is_approximate' => $normalizedUnit !== $targetBase,
        ];
    }

    public function parseInformalMeasure(string $text, string $ingredientName, string $targetBaseUnit): ?array
    {
        $clean = $this->normalizeText($text);
        $clean = rtrim($clean, " \t\n\r\0\x0B.;,-");
        if ($clean === '') {
            return null;
        }

        // Strip parentheses and helper words like "tipo" so "colher (sopa)" -> "colher sopa"
        $clean = str_replace(['(', ')'], ' ', $clean);
        $clean = preg_replace('/\btipo\b/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', ' ', trim($clean)) ?? '';

        // Normalize decimal commas and word quantities
        $clean = preg_replace('/(\d),(\d)/', '$1.$2', $clean) ?? $clean;

        // Replace textual fractions/numbers at the beginning or standalone
        $clean = preg_replace('/\bmeia\b|\bmeio\b/', '0.5', $clean) ?? $clean;
        $clean = preg_replace('/\buma\b|\bum\b/', '1', $clean) ?? $clean;
        $clean = preg_replace('/\bduas\b|\bdois\b/', '2', $clean) ?? $clean;
        $clean = preg_replace('/\btres\b/', '3', $clean) ?? $clean;
        $clean = preg_replace('/\bquatro\b/', '4', $clean) ?? $clean;
        $clean = preg_replace('/\bcinco\b/', '5', $clean) ?? $clean;

        $quantity = null;
        $rest = $clean;

        // Mixed fraction: "1 e 1/2 xicara" or "1 1/2 xicara"
        if (preg_match('/^(\d+(?:\.\d+)?)\s*(?:e\s+)?(\d+)\s*\/\s*(\d+)\s*(.*)$/', $clean, $m)) {
            $denom = (float) $m[3];
            if ($denom > 0) {
                $quantity = (float) $m[1] + ((float) $m[2] / $denom);
                $rest = trim($m[4]);
            }
        } elseif (preg_match('/^(\d+)\s*\/\s*(\d+)\s*(.*)$/', $clean, $m)) {
            $denom = (float) $m[2];
            if ($denom > 0) {
                $quantity = (float) $m[1] / $denom;
                $rest = trim($m[3]);
            }
        } elseif (preg_match('/^(\d+(?:\.\d+)?)\s*(.*)$/', $clean, $m)) {
            $quantity = (float) $m[1];
            $rest = trim($m[2]);
        }

        if ($quantity === null || $quantity <= 0) {
            return null;
        }

        // Strip leading connector "de " (e.g. "2 xicaras de farinha" -> unit "xicaras")
        $unitPart = $this->extractUnitFromRemainder($rest);
        $normalizedUnit = $unitPart !== '' ? $this->normalizeUnit($unitPart) : $targetBaseUnit;

        return $this->toBaseUnit($quantity, $normalizedUnit, $ingredientName, $targetBaseUnit);
    }

    public function toHouseholdEquivalent(float $baseQuantity, string $baseUnit, string $ingredientName): ?array
    {
        if ($baseQuantity <= 0 || !in_array($baseUnit, ['g', 'ml'], true)) {
            return null;
        }

        $rule = $this->findDensityRule($ingredientName);
        $preferredContainer = $rule['preferred_container'] ?? null;

        // If ingredient has a standard Brazilian container (lata/caixa/pacote) and quantity is >= 0.45 of it
        if ($preferredContainer !== null) {
            $containerFactor = $this->resolveFactor($ingredientName, $baseUnit, $preferredContainer);
            if ($containerFactor > 0 && $baseQuantity >= ($containerFactor * 0.45)) {
                $qty = $baseQuantity / $containerFactor;

                return $this->buildHouseholdPayload($qty, $preferredContainer);
            }
        }

        $xicaraFactor = $this->resolveFactor($ingredientName, $baseUnit, 'xicara');
        $colSopaFactor = $this->resolveFactor($ingredientName, $baseUnit, 'colher_sopa');
        $colChaFactor = $this->resolveFactor($ingredientName, $baseUnit, 'colher_cha');

        if ($xicaraFactor > 0 && $baseQuantity >= ($xicaraFactor * 0.24)) {
            return $this->buildHouseholdPayload($baseQuantity / $xicaraFactor, 'xicara');
        }

        if ($colSopaFactor > 0 && $baseQuantity >= ($colSopaFactor * 0.5)) {
            return $this->buildHouseholdPayload($baseQuantity / $colSopaFactor, 'colher_sopa');
        }

        if ($colChaFactor > 0 && $baseQuantity >= ($colChaFactor * 0.25)) {
            return $this->buildHouseholdPayload($baseQuantity / $colChaFactor, 'colher_cha');
        }

        if ($baseUnit === 'g') {
            return $this->buildHouseholdPayload(max(1.0, round($baseQuantity / 0.5)), 'pitada');
        }

        return null;
    }

    public function formatDualDisplay(
        float $baseQuantity,
        string $baseUnit,
        string $ingredientName,
        ?float $displayQuantity = null,
        ?string $displayUnit = null,
        float $multiplier = 1.0
    ): array {
        $scaledBase = $baseQuantity * $multiplier;
        $baseDisplay = $this->formatBaseQuantity($scaledBase, $baseUnit);

        $householdDisplay = null;
        $normalizedDisplayUnit = $displayUnit ? $this->normalizeUnit($displayUnit) : null;

        if ($displayQuantity !== null && $displayQuantity > 0 && $normalizedDisplayUnit !== null && $normalizedDisplayUnit !== $baseUnit) {
            $scaledDisplay = $displayQuantity * $multiplier;
            // When scaling kg/l, keep exact label without '≈'
            $isExactMetric = ($baseUnit === 'g' && $normalizedDisplayUnit === 'kg')
                || ($baseUnit === 'ml' && $normalizedDisplayUnit === 'l');
            $formatted = $this->formatHouseholdValue($scaledDisplay, $normalizedDisplayUnit, !$isExactMetric);
            $householdDisplay = $isExactMetric ? $formatted : $formatted;
        } else {
            $eq = $this->toHouseholdEquivalent($scaledBase, $baseUnit, $ingredientName);
            if ($eq !== null) {
                $householdDisplay = '≈ ' . $eq['formatted'];
            }
        }

        $dualDisplay = $householdDisplay !== null
            ? "{$baseDisplay} ({$householdDisplay})"
            : $baseDisplay;

        return [
            'base_display' => $baseDisplay,
            'household_display' => $householdDisplay,
            'dual_display' => $dualDisplay,
        ];
    }

    public function formatBaseQuantity(float $quantity, string $baseUnit): string
    {
        if ($baseUnit === 'g' && $quantity >= 1000) {
            return $this->formatNumber($quantity / 1000) . ' kg';
        }

        if ($baseUnit === 'ml' && $quantity >= 1000) {
            return $this->formatNumber($quantity / 1000) . ' L';
        }

        return $this->formatNumber($quantity) . ' ' . $baseUnit;
    }

    public function formatUnitLabel(string $unit, float $quantity): string
    {
        $meta = self::SUPPORTED_UNITS[$unit] ?? null;
        if (!$meta) {
            return $unit;
        }

        return $quantity > 1.05 ? $meta['plural'] : $meta['singular'];
    }

    private function buildHouseholdPayload(float $rawQty, string $unit): array
    {
        $rounded = $this->roundToFriendlyFraction($rawQty);
        $formatted = $this->formatHouseholdValue($rounded, $unit, true);

        return [
            'quantity' => $rounded,
            'unit' => $unit,
            'formatted' => $formatted,
        ];
    }

    private function formatHouseholdValue(float $qty, string $unit, bool $useFractions): string
    {
        $label = $this->formatUnitLabel($unit, $qty);
        $qtyStr = $useFractions ? $this->formatFraction($qty) : $this->formatNumber($qty);

        return "{$qtyStr} {$label}";
    }

    private function roundToFriendlyFraction(float $value): float
    {
        if ($value <= 0) {
            return 0.0;
        }

        $whole = floor($value);
        $frac = $value - $whole;

        $candidates = [0.0, 0.25, 0.33, 0.5, 0.67, 0.75, 1.0];
        $best = 0.0;
        $minDiff = 999.0;

        foreach ($candidates as $cand) {
            $diff = abs($frac - $cand);
            if ($diff < $minDiff) {
                $minDiff = $diff;
                $best = $cand;
            }
        }

        $result = $whole + $best;

        return $result > 0 ? $result : 0.25;
    }

    private function formatFraction(float $value): string
    {
        $whole = (int) floor($value + 0.001);
        $frac = $value - $whole;

        $fracStr = match (true) {
            abs($frac - 0.25) < 0.04 => '1/4',
            abs($frac - 0.33) < 0.05 => '1/3',
            abs($frac - 0.50) < 0.04 => '1/2',
            abs($frac - 0.67) < 0.05 => '2/3',
            abs($frac - 0.75) < 0.04 => '3/4',
            default => null,
        };

        if ($fracStr !== null) {
            return $whole > 0 ? "{$whole} e {$fracStr}" : $fracStr;
        }

        if (abs($frac) < 0.05) {
            return (string) max(1, $whole);
        }

        return $this->formatNumber($value);
    }

    private function formatNumber(float $value): string
    {
        $rounded = round($value, 2);
        if (abs($rounded - round($rounded)) < 0.005) {
            return number_format($rounded, 0, ',', '.');
        }

        $formatted = number_format($rounded, 2, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    private function resolveFactor(string $ingredientName, string $targetBase, string $unit): float
    {
        $rule = $this->findDensityRule($ingredientName);

        if ($rule !== null && isset($rule[$targetBase][$unit])) {
            return (float) $rule[$targetBase][$unit];
        }

        // If target is ml and rule only has 'g', approximate 1g ≈ 1ml for non-oils
        if ($rule !== null && $targetBase === 'ml' && isset($rule['g'][$unit])) {
            return (float) $rule['g'][$unit];
        }

        // If target is g and rule only has 'ml', approximate 1ml ≈ 1g
        if ($rule !== null && $targetBase === 'g' && isset($rule['ml'][$unit])) {
            return (float) $rule['ml'][$unit];
        }

        return (float) (self::FALLBACK_FACTORS[$targetBase][$unit] ?? 1.0);
    }

    private function findDensityRule(string $ingredientName): ?array
    {
        $normalized = $this->normalizeText($ingredientName);
        if ($normalized === '') {
            return null;
        }

        foreach (self::DENSITY_RULES as $rule) {
            foreach ($rule['keywords'] as $kw) {
                if (str_contains($normalized, $kw)) {
                    return $rule;
                }
            }
        }

        return null;
    }

    private function isOilIngredient(string $ingredientName): bool
    {
        $normalized = $this->normalizeText($ingredientName);

        return str_contains($normalized, 'oleo') || str_contains($normalized, 'azeite');
    }

    private function extractUnitFromRemainder(string $rest): string
    {
        if ($rest === '') {
            return '';
        }

        $patterns = [
            '/^(xicara(?:s)?(?:\s+(?:de\s+)?cha)?|xic\.?|cups?)\b/',
            '/^(colher(?:es)?(?:\s+de)?\s+sobremesa|col\.?\s*sobrem(?:esa)?)\b/',
            '/^(colher(?:es)?(?:\s+de)?\s+sopa|col\.?\s*sopa|cs|tbsp|tbs|tblsp|tablespoons?)\b/',
            '/^(colher(?:es)?(?:\s+de)?\s+cha|col\.?\s*cha|cc|tsp|teaspoons?)\b/',
            '/^(copo(?:s)?(?:\s+americanos?)?|copo\s+amer\.?)\b/',
            '/^(latinhas?|latas?|cans?|tins?)\b/',
            '/^(caixinhas?|caixas?|cx)\b/',
            '/^(pacotes?|pct|envelopes?|saches?)\b/',
            '/^(tabletes?|barras?|tab\.?)\b/',
            '/^(pitadas?|pinch(?:es)?)\b/',
            '/^(ounces?|oz)\b/',
            '/^(pounds?|lbs?)\b/',
            '/^(quilogramas?|kilos?|kg)\b/',
            '/^(mililitros?|ml)\b/',
            '/^(litros?|lt|l)\b/',
            '/^(gramas?|gr|g)\b/',
            '/^(unidades?|und|un|ovos?)\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rest, $m)) {
                return $m[1];
            }
        }

        // Fallback: take first token before " de "
        $beforeDe = preg_split('/\s+de\s+/', $rest, 2)[0] ?? $rest;

        return trim($beforeDe);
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
