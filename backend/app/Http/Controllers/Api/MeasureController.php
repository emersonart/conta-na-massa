<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CulinaryMeasureConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeasureController extends Controller
{
    public function __construct(
        protected CulinaryMeasureConverter $converter
    ) {}

    /**
     * List supported household and base units grouped by base unit.
     */
    public function units(): JsonResponse
    {
        return response()->json([
            'data' => [
                'g' => $this->converter->availableUnitsFor('g'),
                'ml' => $this->converter->availableUnitsFor('ml'),
                'un' => $this->converter->availableUnitsFor('un'),
            ],
        ]);
    }

    /**
     * Convert a formal or informal culinary measure to base unit + dual display.
     */
    public function convert(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ingredient_name' => ['required', 'string', 'max:200'],
            'target_base_unit' => ['required', 'string', 'in:g,ml,un'],
            'quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'measure_unit' => ['nullable', 'string', 'max:40'],
            'informal_text' => ['nullable', 'string', 'max:120'],
        ]);

        $ingredientName = $validated['ingredient_name'];
        $targetBase = $validated['target_base_unit'];

        if (!empty($validated['informal_text'])) {
            $converted = $this->converter->parseInformalMeasure(
                $validated['informal_text'],
                $ingredientName,
                $targetBase
            );

            if ($converted === null) {
                return response()->json([
                    'message' => 'Não foi possível interpretar a medida informal informada.',
                ], 422);
            }
        } else {
            $quantity = (float) ($validated['quantity'] ?? 0);
            if ($quantity <= 0) {
                return response()->json([
                    'message' => 'Informe uma quantidade válida ou um texto de medida informal.',
                ], 422);
            }

            $measureUnit = $validated['measure_unit'] ?? $targetBase;
            $converted = $this->converter->toBaseUnit(
                $quantity,
                $measureUnit,
                $ingredientName,
                $targetBase
            );
        }

        $dual = $this->converter->formatDualDisplay(
            $converted['base_quantity'],
            $converted['base_unit'],
            $ingredientName,
            $converted['display_quantity'],
            $converted['display_unit']
        );

        return response()->json([
            'data' => array_merge($converted, $dual),
        ]);
    }
}
