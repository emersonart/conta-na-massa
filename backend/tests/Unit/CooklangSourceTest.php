<?php

namespace Tests\Unit;

use App\Services\CatalogSources\CooklangSource;
use App\Services\CulinaryMeasureConverter;
use PHPUnit\Framework\TestCase;

class CooklangSourceTest extends TestCase
{
    public function test_parses_cooklang_metadata_ingredients_and_steps(): void
    {
        $cook = <<<COOK
>> title: Brigadeiro de Panela
>> category: Doces de Festa
>> servings: 20 unidades
>> prep time: 25 minutes
>> tags: festas, alta margem, clássico

Em uma #panela{}, misture @Leite condensado{1%lata}, @Chocolate em pó{3%colheres de sopa} e @Manteiga{1%colher de sopa}.
Cozinhe em fogo baixo por ~{15%minutos} até soltar do fundo.
COOK;

        $source = new CooklangSource(new CulinaryMeasureConverter());
        $dto = $source->parseCookContent($cook, 'brigadeiro');

        $this->assertNotNull($dto);
        $this->assertEquals('brigadeiro-de-panela', $dto->slug);
        $this->assertEquals('Brigadeiro de Panela', $dto->title);
        $this->assertEquals('Doces de Festa', $dto->category);
        $this->assertEquals(20.0, $dto->yieldQuantity);
        $this->assertEquals('unidades', $dto->yieldUnit);
        $this->assertEquals(25, $dto->prepTimeMinutes);
        $this->assertContains('alta margem', $dto->vibeTags);

        $this->assertCount(3, $dto->ingredients);
        $this->assertEquals('Leite condensado', $dto->ingredients[0]['name']);
        $this->assertEquals(395.0, $dto->ingredients[0]['quantity']);
        $this->assertEquals('g', $dto->ingredients[0]['unit']);
        $this->assertEquals('lata', $dto->ingredients[0]['display_unit']);

        $this->assertEquals('Manteiga', $dto->ingredients[2]['name']);
        $this->assertEquals(15.0, $dto->ingredients[2]['quantity']);
        $this->assertEquals('colher_sopa', $dto->ingredients[2]['display_unit']);

        $this->assertStringNotContainsString('@', $dto->instructions);
        $this->assertStringNotContainsString('#panela', $dto->instructions);
    }
}
