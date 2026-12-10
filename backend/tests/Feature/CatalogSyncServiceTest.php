<?php

namespace Tests\Feature;

use App\Models\CatalogRecipe;
use App\Services\CatalogSources\RemoteJsonSource;
use App\Services\CatalogSources\SafeUrlValidator;
use App\Services\CatalogSources\SchemaOrgJsonLdSource;
use App\Services\CatalogSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class CatalogSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_sync_command_is_idempotent_and_supports_dry_run(): void
    {
        $this->artisan('catalog:sync', ['--source' => 'local', '--dry-run' => true])
            ->assertExitCode(0);
        $this->assertEquals(0, CatalogRecipe::count());

        $this->artisan('catalog:sync', ['--source' => 'local'])
            ->assertExitCode(0);
        $count = CatalogRecipe::count();
        $this->assertGreaterThanOrEqual(30, $count);

        // Second run skips unchanged entries
        $this->artisan('catalog:sync', ['--source' => 'local'])
            ->expectsOutputToContain('0 criada(s), 0 atualizada(s)')
            ->assertExitCode(0);
        $this->assertEquals($count, CatalogRecipe::count());
    }

    public function test_remote_json_sync_creates_and_updates_on_content_hash_change(): void
    {
        Http::fake([
            'https://example.com/recipes.json' => Http::sequence()
                ->push([
                    [
                        'slug' => 'bolo-fuba-vovo',
                        'title' => 'Bolo de Fubá da Vovó',
                        'category' => 'Bolos Caseiros',
                        'yield_quantity' => 10,
                        'yield_unit' => 'fatias',
                        'prep_time_minutes' => 45,
                        'vibe_tags' => ['clássico', 'baixo custo'],
                        'ingredients' => [
                            ['name' => 'Fubá mimoso', 'quantity' => 300, 'unit' => 'g'],
                            ['name' => 'Açúcar refinado', 'quantity' => 180, 'unit' => 'g'],
                        ],
                        'instructions' => 'Misture e asse a 180 °C.',
                    ],
                ], 200)
                ->push([
                    [
                        'slug' => 'bolo-fuba-vovo',
                        'title' => 'Bolo de Fubá da Vovó (Atualizado)',
                        'category' => 'Bolos Caseiros',
                        'yield_quantity' => 12,
                        'yield_unit' => 'fatias',
                        'prep_time_minutes' => 45,
                        'vibe_tags' => ['clássico', 'baixo custo'],
                        'ingredients' => [
                            ['name' => 'Fubá mimoso', 'quantity' => 300, 'unit' => 'g'],
                            ['name' => 'Açúcar refinado', 'quantity' => 180, 'unit' => 'g'],
                        ],
                        'instructions' => 'Misture e asse a 180 °C por 40 min.',
                    ],
                ], 200),
        ]);

        $this->artisan('catalog:sync', [
            '--source' => 'remote-json',
            '--url' => 'https://example.com/recipes.json',
        ])
            ->expectsOutputToContain('1 criada(s), 0 atualizada(s)')
            ->assertExitCode(0);

        $this->assertDatabaseHas('catalog_recipes', [
            'slug' => 'bolo-fuba-vovo',
            'title' => 'Bolo de Fubá da Vovó',
            'source' => 'remote_json',
        ]);

        $this->artisan('catalog:sync', [
            '--source' => 'remote-json',
            '--url' => 'https://example.com/recipes.json',
        ])
            ->expectsOutputToContain('0 criada(s), 1 atualizada(s)')
            ->assertExitCode(0);

        $this->assertDatabaseHas('catalog_recipes', [
            'slug' => 'bolo-fuba-vovo',
            'title' => 'Bolo de Fubá da Vovó (Atualizado)',
        ]);
    }

    public function test_wikilivros_sync_parses_wikitext_and_sets_cc_by_sa_license(): void
    {
        $wikitext = <<<WIKI
== Bolo areia - 1 ==
==='''Ingredientes e Preparo:'''===

* 2 xícaras (chá) de [[Farinha de trigo]] --
* 1 lata de '''Leite condensado''';
* 1 colher (sopa) de margarina;
* 3 ovos

:'''Preparo:'''

# Bata a margarina e misture os ingredientes.
# Asse por 35 minutos.
WIKI;

        Http::fake([
            'https://pt.wikibooks.org/w/api.php*' => Http::sequence()
                ->push([
                    'query' => [
                        'categorymembers' => [
                            ['pageid' => 8832, 'title' => 'Livro de receitas/Bolos'],
                            ['pageid' => 12345, 'title' => 'Livro de receitas/Bolo areia'],
                        ],
                    ],
                ], 200)
                ->push([
                    'query' => [
                        'pages' => [
                            '12345' => [
                                'pageid' => 12345,
                                'title' => 'Livro de receitas/Bolo areia',
                                'revisions' => [
                                    [
                                        'slots' => [
                                            'main' => ['*' => $wikitext],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $this->artisan('catalog:sync', [
            '--source' => 'wikilivros',
            '--category' => 'Bolos',
            '--limit' => 5,
        ])
            ->expectsOutputToContain('1 criada(s)')
            ->assertExitCode(0);

        Http::assertSent(function ($request) {
            $data = $request->data();
            if (($data['list'] ?? null) === 'categorymembers') {
                return ($data['cmtitle'] ?? '') === 'Categoria:Bolos';
            }

            return true;
        });

        $recipe = CatalogRecipe::where('slug', 'bolo-areia')->first();
        $this->assertNotNull($recipe);
        $this->assertEquals('wikilivros', $recipe->source);
        $this->assertEquals('CC BY-SA 4.0', $recipe->license);
        $this->assertStringContainsString('pt.wikibooks.org', (string) $recipe->source_url);
        $this->assertCount(4, $recipe->ingredients);
        $this->assertEquals(240.0, $recipe->ingredients[0]['quantity']);
        $this->assertEquals(395.0, $recipe->ingredients[1]['quantity']);
        $this->assertEquals(15.0, $recipe->ingredients[2]['quantity']);
        $this->assertEquals('colher_sopa', $recipe->ingredients[2]['display_unit']);
        $this->assertStringContainsString('1. Bata a margarina', $recipe->instructions);
    }

    public function test_afrodite_json_sync_filters_and_normalizes_recipes(): void
    {
        Http::fake([
            'https://raw.githubusercontent.com/adrianosferreira/afrodite.json/master/afrodite.json' => Http::response([
                [
                    '_id' => ['$oid' => '5744eff20ca7832b5c745a48'],
                    'nome' => 'Brownie de Chocolate com Gengibre',
                    'secao' => [
                        [
                            'nome' => ' Ingredientes',
                            'conteudo' => [
                                '250 g de chocolate meio amargo',
                                '200 g de manteiga sem sal',
                                '1 colher (chá) de fermento em pó',
                                "\u{00A0}",
                            ],
                        ],
                        [
                            'nome' => ' Modo de Preparo',
                            'conteudo' => [
                                '1 - Derreta o chocolate com a manteiga.',
                                '2 - Asse a 180°C por 35 minutos.',
                            ],
                        ],
                    ],
                ],
                [
                    '_id' => ['$oid' => '5744eff20ca7832b5c745a49'],
                    'nome' => 'Salada Verde Simples',
                    'secao' => [
                        ['nome' => ' Ingredientes', 'conteudo' => ['1 alface']],
                        ['nome' => ' Modo de Preparo', 'conteudo' => ['Lave e sirva.']],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('catalog:sync', [
            '--source' => 'afrodite',
            '--limit' => 10,
        ])
            ->expectsOutputToContain('1 criada(s)')
            ->assertExitCode(0);

        $recipe = CatalogRecipe::where('slug', 'brownie-de-chocolate-com-gengibre')->first();
        $this->assertNotNull($recipe);
        $this->assertEquals('afrodite_json', $recipe->source);
        $this->assertCount(3, $recipe->ingredients);
        $this->assertEquals(4.0, $recipe->ingredients[2]['quantity']);
        $this->assertDatabaseMissing('catalog_recipes', ['slug' => 'salada-verde-simples']);
    }

    public function test_themealdb_sync_imports_desserts_and_converts_measures(): void
    {
        Http::fake([
            'https://www.themealdb.com/api/json/v1/1/filter.php*' => Http::response([
                'meals' => [
                    ['idMeal' => '53049', 'strMeal' => 'Apam balik'],
                ],
            ], 200),
            'https://www.themealdb.com/api/json/v1/1/lookup.php*' => Http::response([
                'meals' => [
                    [
                        'idMeal' => '53049',
                        'strMeal' => 'Apam balik',
                        'strCategory' => 'Dessert',
                        'strArea' => 'Malaysian',
                        'strInstructions' => 'Mix milk, oil and egg together.',
                        'strIngredient1' => 'Milk',
                        'strMeasure1' => '200ml',
                        'strIngredient2' => 'Flour',
                        'strMeasure2' => '2 cups',
                        'strIngredient3' => 'Butter',
                        'strMeasure3' => '2 oz',
                        'strIngredient4' => '',
                        'strMeasure4' => '',
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('catalog:sync', [
            '--source' => 'themealdb',
            '--category' => 'Dessert',
            '--limit' => 5,
        ])
            ->expectsOutputToContain('1 criada(s)')
            ->assertExitCode(0);

        $recipe = CatalogRecipe::where('slug', 'apam-balik')->first();
        $this->assertNotNull($recipe);
        $this->assertEquals('themealdb', $recipe->source);
        $this->assertEquals('Sobremesas', $recipe->category);
        $this->assertCount(3, $recipe->ingredients);
        $this->assertEquals(200.0, $recipe->ingredients[0]['quantity']);
        $this->assertEquals(240.0, $recipe->ingredients[1]['quantity']);
        $this->assertEquals(56.7, $recipe->ingredients[2]['quantity']);
    }

    public function test_import_url_command_extracts_schema_org_json_ld_recipe(): void
    {
        $html = <<<HTML
<!doctype html>
<html>
<head>
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "Recipe",
        "name": "Bolo Gelado de Laranja",
        "description": "Receita cítrica fofinha",
        "recipeCategory": "Bolos Caseiros",
        "recipeYield": "12 fatias",
        "prepTime": "PT45M",
        "recipeIngredient": [
          "2 xícaras de Farinha de trigo",
          "1 xícara de Açúcar refinado",
          "200 ml de Suco de laranja"
        ],
        "recipeInstructions": [
          { "@type": "HowToStep", "text": "Bata os líquidos e misture os secos." },
          { "@type": "HowToStep", "text": "Asse a 180 °C por 35 minutos." }
        ]
      }
    ]
  }
  </script>
</head>
<body></body>
</html>
HTML;

        Http::fake([
            'https://receitas.example.org/bolo-laranja' => Http::response($html, 200),
        ]);

        $this->artisan('catalog:import-url', [
            'url' => 'https://receitas.example.org/bolo-laranja',
            '--category' => 'Bolos Caseiros',
        ])
            ->expectsOutputToContain('1 criada(s)')
            ->assertExitCode(0);

        $recipe = CatalogRecipe::where('slug', 'bolo-gelado-de-laranja')->first();
        $this->assertNotNull($recipe);
        $this->assertEquals('schema_org', $recipe->source);
        $this->assertEquals(45, $recipe->prep_time_minutes);
        $this->assertEquals(12.0, (float) $recipe->yield_quantity);
        $this->assertCount(3, $recipe->ingredients);
        $this->assertEquals(240.0, $recipe->ingredients[0]['quantity']);
    }

    public function test_ssrf_validator_blocks_loopback_private_and_metadata_urls(): void
    {
        Http::fake();

        $blockedUrls = [
            'http://127.0.0.1/admin',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.1/internal.json',
            'http://localhost/recipes.json',
            'file:///etc/passwd',
        ];

        foreach ($blockedUrls as $url) {
            $threw = false;
            try {
                SafeUrlValidator::validate($url, true);
            } catch (InvalidArgumentException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Expected SafeUrlValidator to block {$url}");
        }

        $syncService = app(CatalogSyncService::class);
        $remoteSource = app(RemoteJsonSource::class);
        $jsonLdSource = app(SchemaOrgJsonLdSource::class);

        $remoteBlocked = false;
        try {
            $syncService->sync($remoteSource, ['url' => 'http://169.254.169.254/latest/meta-data/']);
        } catch (InvalidArgumentException) {
            $remoteBlocked = true;
        }
        $this->assertTrue($remoteBlocked);

        $jsonLdBlocked = false;
        try {
            $syncService->sync($jsonLdSource, ['url' => 'http://127.0.0.1/secret']);
        } catch (InvalidArgumentException) {
            $jsonLdBlocked = true;
        }
        $this->assertTrue($jsonLdBlocked);

        Http::assertNothingSent();
    }
}
