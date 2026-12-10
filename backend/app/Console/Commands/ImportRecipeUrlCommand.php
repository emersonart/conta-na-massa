<?php

namespace App\Console\Commands;

use App\Services\CatalogSources\SchemaOrgJsonLdSource;
use App\Services\CatalogSyncService;
use Illuminate\Console\Command;
use Throwable;

class ImportRecipeUrlCommand extends Command
{
    protected $signature = 'catalog:import-url
        {url : URL pública contendo marcação Schema.org Recipe (JSON-LD)}
        {--category=Geral : Categoria para classificar a receita importada}
        {--dry-run : Simula a importação sem gravar no banco}';

    protected $description = 'Importa uma receita pública via Schema.org JSON-LD para o catálogo';

    public function handle(
        CatalogSyncService $syncService,
        SchemaOrgJsonLdSource $jsonLdSource
    ): int {
        $url = (string) $this->argument('url');
        $category = (string) $this->option('category');
        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $syncService->sync($jsonLdSource, [
                'url' => $url,
                'category' => $category,
            ], $dryRun);
        } catch (Throwable $e) {
            $this->error('Erro ao importar URL: ' . $e->getMessage());

            return self::FAILURE;
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info(
            "{$prefix}Importação via URL concluída: "
            . "{$stats['created']} criada(s), {$stats['updated']} atualizada(s), "
            . "{$stats['skipped']} inalterada(s), {$stats['failed']} falha(s)."
        );

        return self::SUCCESS;
    }
}
