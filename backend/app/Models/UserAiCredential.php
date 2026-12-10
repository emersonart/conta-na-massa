<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAiCredential extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id',
        'is_active',
        'preset',
        'protocol',
        'base_url',
        'model',
        'api_key_encrypted',
        'key_hint',
        'last_verified_at',
    ];

    protected $hidden = [
        'api_key_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'api_key_encrypted' => 'encrypted',
            'last_verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasApiKey(): bool
    {
        return ! empty($this->getRawOriginal('api_key_encrypted'));
    }

    public static function maskKey(string $plainKey): string
    {
        $trimmed = trim($plainKey);
        $length = mb_strlen($trimmed);

        if ($length < 8) {
            return '••••';
        }

        if ($length >= 12) {
            return mb_substr($trimmed, 0, 3).'••••'.mb_substr($trimmed, -4);
        }

        return '••••'.mb_substr($trimmed, -4);
    }
}
