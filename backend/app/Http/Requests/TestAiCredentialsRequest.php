<?php

namespace App\Http\Requests;

use App\Rules\SafeAiBaseUrl;
use App\Services\AiProviderCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TestAiCredentialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'preset' => ['required', 'string', Rule::in(AiProviderCatalog::presetIds())],
            'protocol' => ['required', 'string', Rule::in(AiProviderCatalog::protocolIds())],
            'base_url' => ['nullable', 'string', 'max:500', new SafeAiBaseUrl],
            'model' => ['required', 'string', 'max:150'],
            'api_key' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $protocol = (string) $this->input('protocol');
            $preset = (string) $this->input('preset');
            $presetDef = AiProviderCatalog::findPreset($preset);

            $baseUrl = trim((string) $this->input('base_url', ''));
            if ($baseUrl === '' && ! empty($presetDef['base_url'])) {
                $baseUrl = (string) $presetDef['base_url'];
            }

            if ($protocol !== 'gemini' && $baseUrl === '') {
                $validator->errors()->add('base_url', 'Informe a URL base para testar a conexão.');
            }

            $incomingKey = trim((string) $this->input('api_key', ''));
            $hasExistingKey = $this->user()?->aiCredential()->first()?->hasApiKey() ?? false;
            if ($incomingKey === '' && ! $hasExistingKey) {
                $validator->errors()->add('api_key', 'Informe a chave de API ou salve uma credencial antes de testar.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'model.required' => 'Informe o modelo para testar a conexão.',
            'preset.in' => 'Provedor selecionado inválido.',
            'protocol.in' => 'Protocolo selecionado inválido.',
        ];
    }
}
