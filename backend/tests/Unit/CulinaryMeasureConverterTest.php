<?php

namespace Tests\Unit;

use App\Services\CulinaryMeasureConverter;
use PHPUnit\Framework\TestCase;

class CulinaryMeasureConverterTest extends TestCase
{
    private CulinaryMeasureConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->converter = new CulinaryMeasureConverter();
    }

    public function test_converts_household_measures_using_brazilian_ingredient_densities(): void
    {
        $flour = $this->converter->toBaseUnit(2, 'xicara', 'Farinha de Trigo', 'g');
        $this->assertEquals(240.0, $flour['base_quantity']);
        $this->assertEquals('g', $flour['base_unit']);
        $this->assertEquals('xicara', $flour['display_unit']);
        $this->assertTrue($flour['is_approximate']);

        $sugar = $this->converter->toBaseUnit(1, 'xícara', 'Açúcar Refinado', 'g');
        $this->assertEquals(180.0, $sugar['base_quantity']);

        $butter = $this->converter->toBaseUnit(3, 'colher de sopa', 'Manteiga sem sal', 'g');
        $this->assertEquals(45.0, $butter['base_quantity']);

        $condensed = $this->converter->toBaseUnit(1, 'lata', 'Leite condensado', 'g');
        $this->assertEquals(395.0, $condensed['base_quantity']);

        $cream = $this->converter->toBaseUnit(2, 'caixinha', 'Creme de leite', 'g');
        $this->assertEquals(400.0, $cream['base_quantity']);

        $milk = $this->converter->toBaseUnit(1.5, 'xicara', 'Leite integral', 'ml');
        $this->assertEquals(360.0, $milk['base_quantity']);
        $this->assertEquals('ml', $milk['base_unit']);
    }

    public function test_converts_exact_metric_units_without_approximation(): void
    {
        $kg = $this->converter->toBaseUnit(1.5, 'kg', 'Farinha de Trigo', 'g');
        $this->assertEquals(1500.0, $kg['base_quantity']);
        $this->assertFalse($kg['is_approximate']);

        $liters = $this->converter->toBaseUnit(2, 'L', 'Leite integral', 'ml');
        $this->assertEquals(2000.0, $liters['base_quantity']);
        $this->assertFalse($liters['is_approximate']);
    }

    public function test_parses_informal_brazilian_measure_expressions(): void
    {
        $halfCup = $this->converter->parseInformalMeasure('1/2 xícara', 'Açúcar', 'g');
        $this->assertNotNull($halfCup);
        $this->assertEquals(90.0, $halfCup['base_quantity']);
        $this->assertEquals('xicara', $halfCup['display_unit']);

        $halfCan = $this->converter->parseInformalMeasure('meia lata', 'Leite condensado', 'g');
        $this->assertNotNull($halfCan);
        $this->assertEquals(197.5, $halfCan['base_quantity']);
        $this->assertEquals('lata', $halfCan['display_unit']);

        $mixedSpoon = $this->converter->parseInformalMeasure('1 e 1/2 colher de sopa', 'Manteiga', 'g');
        $this->assertNotNull($mixedSpoon);
        $this->assertEquals(22.5, $mixedSpoon['base_quantity']);
        $this->assertEquals('colher_sopa', $mixedSpoon['display_unit']);

        $grams = $this->converter->parseInformalMeasure('250g', 'Chocolate', 'g');
        $this->assertNotNull($grams);
        $this->assertEquals(250.0, $grams['base_quantity']);
        $this->assertEquals('g', $grams['display_unit']);

        $parenSpoon = $this->converter->parseInformalMeasure('1 colher (sopa) de manteiga;', 'Manteiga', 'g');
        $this->assertNotNull($parenSpoon);
        $this->assertEquals(15.0, $parenSpoon['base_quantity']);
        $this->assertEquals('colher_sopa', $parenSpoon['display_unit']);

        $parenCup = $this->converter->parseInformalMeasure('2 copos (tipo americano) de açúcar', 'Açúcar', 'g');
        $this->assertNotNull($parenCup);
        $this->assertEquals(290.0, $parenCup['base_quantity']);
        $this->assertEquals('copo_americano', $parenCup['display_unit']);

        $parenXic = $this->converter->parseInformalMeasure('1 xícara (chá) de farinha', 'Farinha', 'g');
        $this->assertNotNull($parenXic);
        $this->assertEquals(120.0, $parenXic['base_quantity']);
        $this->assertEquals('xicara', $parenXic['display_unit']);

        $oz = $this->converter->parseInformalMeasure('2 oz', 'Butter', 'g');
        $this->assertNotNull($oz);
        $this->assertEquals(56.7, $oz['base_quantity']);
        $this->assertEquals('oz', $oz['display_unit']);

        $lb = $this->converter->parseInformalMeasure('1 lb', 'Flour', 'g');
        $this->assertNotNull($lb);
        $this->assertEquals(453.6, $lb['base_quantity']);
        $this->assertEquals('lb', $lb['display_unit']);
    }

    public function test_computes_household_equivalent_and_dual_display(): void
    {
        $eq = $this->converter->toHouseholdEquivalent(240, 'g', 'Farinha de Trigo');
        $this->assertNotNull($eq);
        $this->assertEquals('xicara', $eq['unit']);
        $this->assertEquals('2 xícaras', $eq['formatted']);

        $dualInferred = $this->converter->formatDualDisplay(240, 'g', 'Farinha de Trigo');
        $this->assertEquals('240 g', $dualInferred['base_display']);
        $this->assertEquals('≈ 2 xícaras', $dualInferred['household_display']);
        $this->assertEquals('240 g (≈ 2 xícaras)', $dualInferred['dual_display']);

        $dualExplicit = $this->converter->formatDualDisplay(395, 'g', 'Leite condensado', 1, 'lata', 2);
        $this->assertEquals('790 g', $dualExplicit['base_display']);
        $this->assertEquals('2 latas', $dualExplicit['household_display']);
        $this->assertEquals('790 g (2 latas)', $dualExplicit['dual_display']);
    }
}
