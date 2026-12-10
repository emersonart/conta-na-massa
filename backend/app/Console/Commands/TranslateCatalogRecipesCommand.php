<?php

namespace App\Console\Commands;

use App\Models\CatalogRecipe;
use App\Services\CatalogTranslationService;
use Illuminate\Console\Command;
use Throwable;

class TranslateCatalogRecipesCommand extends Command
{
    protected $signature = 'catalog:translate
        {--to=pt-BR : Idioma alvo da tradução (ex: pt-BR, en, es)}
        {--source= : Filtrar por fonte (ex: themealdb)}
        {--limit=20 : Máximo de receitas a traduzir por execução}
        {--force : Re-traduz mesmo receitas que já possuem tradução salva}';

    protected $description = 'Traduz receitas do catálogo preservando os dados originais intactos';

    public function handle(CatalogTranslationService $translationService): int
    {
        $targetLocale = $translationService->normalizeLocale((string) $this->option('to'));
        $source = $this->option('source');
        $limit = max(1, (int) $this->option('limit'));
        $force = (bool) $this->option('force');

        $query = CatalogRecipe::where('is_active', true)
            ->where('language', '!=', $targetLocale);

        if (!empty($source)) {
            $query->where('source', (string) $source);
        }

        $candidates = $query->orderBy('created_at', 'desc')->get();

        $translated = 0;
        $skipped = 0;
        $failed = 0;
        $processed = 0;

        foreach ($candidates as $recipe) {
            if ($processed >= $limit) {
                break;
            }

            $existing = is_array($recipe->translations) ? $recipe->translations : [];
            if (!$force && isset($existing[$targetLocale])) {
                $skipped++;
                continue;
            }

            $processed++;
            try {
                $result = $translationService->translate($recipe, $targetLocale, $force);
                if ($result['status'] === 'translated') {
                    $translated++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $failed++;
                $this->warn("Falha ao traduzir \"{$recipe->title}\": {$e->getMessage()}");
            }
        }

        $this->info(
            "Tradução para {$targetLocale} concluída: "
            . "{$translated} traduzida(s), {$skipped} ignorada(s)/em cache, {$failed} falha(s)."
        );

        return $failed > 0 && $translated === 0 ? self::FAILURE : self::SUCCESS;
    }
}
