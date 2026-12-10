<?php

namespace App\Services\CatalogSources;

interface RecipeSourceInterface
{
    public function getName(): string;

    /**
     * Fetch normalized recipe DTOs from this source.
     *
     * @param array<string, mixed> $options
     * @return iterable<CatalogRecipeData>
     */
    public function fetch(array $options = []): iterable;
}
