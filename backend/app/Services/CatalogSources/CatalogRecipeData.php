<?php

namespace App\Services\CatalogSources;

use Illuminate\Support\Str;

readonly class CatalogRecipeData
{
    public function __construct(
        public string $slug,
        public string $source,
        public ?string $sourceId,
        public ?string $sourceUrl,
        public string $license,
        public string $title,
        public ?string $description,
        public string $category,
        public float $yieldQuantity,
        public string $yieldUnit,
        public int $prepTimeMinutes,
        public string $difficulty,
        public string $estimatedCostTier,
        public array $vibeTags,
        public array $ingredients,
        public string $instructions,
        public bool $isActive = true,
        public string $language = 'pt-BR',
    ) {}

    public function toArray(): array
    {
        return [
            'slug' => Str::slug($this->slug),
            'source' => $this->source,
            'source_id' => $this->sourceId,
            'source_url' => $this->sourceUrl,
            'license' => $this->license,
            'language' => $this->language,
            'title' => trim($this->title),
            'description' => $this->description !== null ? trim($this->description) : null,
            'category' => trim($this->category),
            'yield_quantity' => max(1.0, $this->yieldQuantity),
            'yield_unit' => trim($this->yieldUnit) ?: 'porções',
            'prep_time_minutes' => max(0, $this->prepTimeMinutes),
            'difficulty' => $this->difficulty ?: 'facil',
            'estimated_cost_tier' => $this->estimatedCostTier ?: 'medio',
            'vibe_tags' => array_values(array_unique(array_filter(array_map(
                fn ($t) => mb_strtolower(trim((string) $t), 'UTF-8'),
                $this->vibeTags
            )))),
            'ingredients' => $this->ingredients,
            'instructions' => trim($this->instructions),
            'is_active' => $this->isActive,
        ];
    }

    public function contentHash(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
