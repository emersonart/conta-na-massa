<?php

namespace App\Http\Requests;

use App\Rules\SafeAiBaseUrl;
use App\Services\AiProviderCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FetchAiModelsRequest extends FormRequest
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
                $validator->errors()->add('base_url', 'Informe a URL base para buscar os modelos.');
            }

            $isPublicOpenRouter = $preset === 'openrouter' && $protocol === 'openai_compatible';
            if ($isPublicOpenRouter) {
                return;
            }

            $incomingKey = trim((string) $this->input('api_key', ''));
            $hasExistingKey = $this->user()?->aiCredential()->first()?->hasApiKey() ?? false;
            if ($incomingKey === '' && ! $hasExistingKey) {
                $validator->errors()->add('api_key', 'Informe a chave de API ou salve uma credencial para listar os modelos.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'preset.in' => 'Provedor selecionado inválido.',
            'protocol.in' => 'Protocolo selecionado inválido.',
            'base_url.max' => 'A URL base não pode exceder 500 caracteres.',
            'api_key.max' => 'A chave de API não pode exceder 500 caracteres.',
        ];
    }
}
