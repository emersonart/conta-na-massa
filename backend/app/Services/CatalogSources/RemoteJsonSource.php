<?php

namespace App\Services\CatalogSources;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class RemoteJsonSource implements RecipeSourceInterface
{
    public function __construct(
        protected LocalJsonSource $jsonMapper
    ) {}

    public function getName(): string
    {
        return 'remote_json';
    }

    public function fetch(array $options = []): iterable
    {
        $url = (string) ($options['url'] ?? config('services.recipe_catalog.source_url', ''));
        $validatedUrl = SafeUrlValidator::validate($url);

        $response = Http::timeout(15)
            ->acceptJson()
            ->withUserAgent('ContaNaMassa/1.0 (OpenSource Recipe Sync)')
            ->get($validatedUrl);

        if (!$response->successful()) {
            throw new RuntimeException("Falha ao baixar JSON remoto (HTTP {$response->status()}).");
        }

        $decoded = $response->json();
        if (!is_array($decoded)) {
            throw new RuntimeException('Resposta remota não contém um array JSON válido de receitas.');
        }

        // Support either top-level array or { "recipes": [...] }
        $items = array_is_list($decoded) ? $decoded : ($decoded['recipes'] ?? $decoded['data'] ?? []);
        if (!is_array($items)) {
            throw new RuntimeException('Formato JSON remoto não reconhecido.');
        }

        return $this->jsonMapper->mapItems($items, $this->getName(), $validatedUrl);
    }
}
