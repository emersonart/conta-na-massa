<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CatalogRecipe extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'slug',
        'source',
        'source_id',
        'source_url',
        'license',
        'language',
        'content_hash',
        'title',
        'description',
        'category',
        'yield_quantity',
        'yield_unit',
        'prep_time_minutes',
        'difficulty',
        'estimated_cost_tier',
        'vibe_tags',
        'ingredients',
        'instructions',
        'translations',
        'is_active',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'yield_quantity' => 'decimal:2',
            'prep_time_minutes' => 'integer',
            'vibe_tags' => 'array',
            'ingredients' => 'array',
            'translations' => 'array',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
