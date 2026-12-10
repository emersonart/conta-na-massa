<?php

namespace App\Console\Commands;

use App\Services\CatalogSources\AfroditeJsonSource;
use App\Services\CatalogSources\CooklangSource;
use App\Services\CatalogSources\LocalJsonSource;
use App\Services\CatalogSources\RemoteJsonSource;
use App\Services\CatalogSources\TheMealDbSource;
use App\Services\CatalogSources\WikilivrosSource;
use App\Services\CatalogSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncRecipeCatalogCommand extends Command
{
    protected $signature = 'catalog:sync
        {--source=local : Fonte de dados (local, remote-json, cooklang, wikilivros, afrodite, themealdb)}
        {--url= : URL remota (para remote-json ou afrodite)}
        {--path= : Caminho local do arquivo JSON ou pasta Cooklang}
        {--category=Bolos : Categoria (ex: Bolos/Doces no Wikilivros, Dessert no TheMealDB)}
        {--filter= : Palavras-chave CSV para filtrar receitas (usado em afrodite; "all" para importar sem filtro)}
        {--limit=30 : Limite de receitas a buscar}
        {--translate= : Traduz automaticamente receitas de outro idioma (ex: pt-BR)}
        {--dry-run : Simula a sincronização sem gravar no banco}';

    protected $description = 'Sincroniza o catálogo compartilhado de receitas a partir de fontes locais ou externas';

    public function handle(
        CatalogSyncService $syncService,
        LocalJsonSource $localJsonSource,
        RemoteJsonSource $remoteJsonSource,
        CooklangSource $cooklangSource,
        WikilivrosSource $wikilivrosSource,
        AfroditeJsonSource $afroditeJsonSource,
        TheMealDbSource $theMealDbSource
    ): int {
        $sourceName = strtolower((string) $this->option('source'));
        $dryRun = (bool) $this->option('dry-run');

        $source = match ($sourceName) {
            'local', 'curated_json' => $localJsonSource,
            'remote-json', 'remote_json' => $remoteJsonSource,
            'cooklang' => $cooklangSource,
            'wikilivros' => $wikilivrosSource,
            'afrodite', 'afrodite-json', 'afrodite_json' => $afroditeJsonSource,
            'themealdb' => $theMealDbSource,
            default => null,
        };

        if ($source === null) {
            $this->error("Fonte desconhecida: {$sourceName}. Use: local, remote-json, cooklang, wikilivros, afrodite ou themealdb.");

            return self::FAILURE;
        }

        $options = array_filter([
            'url' => $this->option('url'),
            'path' => $this->option('path'),
            'category' => $this->option('category'),
            'filter' => $this->option('filter'),
            'limit' => $this->option('limit') ? (int) $this->option('limit') : null,
            'translate' => $this->option('translate'),
        ], fn ($v) => $v !== null && $v !== '');

        try {
            $stats = $syncService->sync($source, $options, $dryRun);
        } catch (Throwable $e) {
            $this->error('Erro na sincronização: ' . $e->getMessage());

            return self::FAILURE;
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $transMsg = $this->option('translate')
            ? ", {$stats['translated']} traduzida(s) ({$stats['translation_failed']} falha(s) na tradução)"
            : '';
        $this->info(
            "{$prefix}Sincronização ({$sourceName}) concluída: "
            . "{$stats['created']} criada(s), {$stats['updated']} atualizada(s), "
            . "{$stats['skipped']} inalterada(s), {$stats['failed']} falha(s){$transMsg}."
        );

        return self::SUCCESS;
    }
}
