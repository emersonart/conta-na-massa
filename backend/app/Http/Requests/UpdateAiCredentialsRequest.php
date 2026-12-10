<?php

namespace App\Http\Requests;

use App\Rules\SafeAiBaseUrl;
use App\Services\AiProviderCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAiCredentialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
            'preset' => ['required', 'string', Rule::in(AiProviderCatalog::presetIds())],
            'protocol' => ['required', 'string', Rule::in(AiProviderCatalog::protocolIds())],
            'base_url' => ['nullable', 'string', 'max:500', new SafeAiBaseUrl],
            'model' => ['nullable', 'string', 'max:150'],
            'api_key' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->boolean('is_active')) {
                return;
            }

            $protocol = (string) $this->input('protocol');
            $preset = (string) $this->input('preset');
            $presetDef = AiProviderCatalog::findPreset($preset);

            $baseUrl = trim((string) $this->input('base_url', ''));
            if ($baseUrl === '' && ! empty($presetDef['base_url'])) {
                $baseUrl = (string) $presetDef['base_url'];
            }

            if ($protocol !== 'gemini' && $baseUrl === '') {
                $validator->errors()->add('base_url', 'Informe a URL base do provedor.');
            }

            $model = trim((string) $this->input('model', ''));
            if ($model === '') {
                $validator->errors()->add('model', 'Informe o identificador do modelo.');
            }

            $incomingKey = trim((string) $this->input('api_key', ''));
            $hasExistingKey = $this->user()?->aiCredential()->first()?->hasApiKey() ?? false;
            if ($incomingKey === '' && ! $hasExistingKey) {
                $validator->errors()->add('api_key', 'Informe sua chave de API para ativar as credenciais próprias.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'preset.in' => 'Provedor selecionado inválido.',
            'protocol.in' => 'Protocolo selecionado inválido.',
            'base_url.max' => 'A URL base não pode exceder 500 caracteres.',
            'model.max' => 'O nome do modelo não pode exceder 150 caracteres.',
            'api_key.max' => 'A chave de API não pode exceder 500 caracteres.',
        ];
    }
}
