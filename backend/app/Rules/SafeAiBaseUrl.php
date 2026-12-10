<?php

namespace App\Rules;

use App\Services\ExternalUrlValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeAiBaseUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || trim((string) $value) === '') {
            return;
        }

        $result = ExternalUrlValidator::validate((string) $value);
        if (! $result['valid']) {
            $fail($result['error'] ?? 'URL base inválida.');
        }
    }
}
