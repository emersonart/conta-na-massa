import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertCircle,
  Check,
  CheckCircle2,
  ExternalLink,
  Eye,
  EyeOff,
  KeyRound,
  Lock,
  PlugZap,
  RefreshCw,
  Search,
  ShieldCheck,
  Trash2,
} from 'lucide-react';
import { Modal } from '../ui/Modal';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { Badge } from '../ui/Badge';
import { useAiStore } from '../../stores/aiStore';
import type { AiProtocol } from '../../types';

interface AiCredentialsModalProps {
  isOpen: boolean;
  onClose: () => void;
}

function hashAccessValue(value: string): string {
  let hash = 2166136261;
  for (let i = 0; i < value.length; i++) {
    hash ^= value.charCodeAt(i);
    hash = Math.imul(hash, 16777619);
  }
  return (hash >>> 0).toString(16);
}

function buildModelsContextKey(
  preset: string,
  protocol: AiProtocol,
  baseUrl: string,
  apiKey: string,
  savedKeyHint: string | null | undefined,
  hasSavedKey: boolean | undefined
): string {
  const normalizedUrl = protocol === 'gemini' ? '' : baseUrl.trim().replace(/\/+$/, '');
  const trimmedKey = apiKey.trim();
  const keyPart = trimmedKey !== ''
    ? `typed:${hashAccessValue(trimmedKey)}`
    : savedKeyHint
    ? `saved:${savedKeyHint}`
    : hasSavedKey
    ? 'saved:present'
    : 'none';

  return `${preset}|${protocol}|${normalizedUrl}|${keyPart}`;
}

function extractApiError(error: any, fallback: string): string {
  const errors = error?.response?.data?.errors as Record<string, string[]> | undefined;
  if (errors) {
    const first = Object.values(errors).flat()[0];
    if (first) return first;
  }
  return error?.response?.data?.message || fallback;
}

export const AiCredentialsModal: React.FC<AiCredentialsModalProps> = ({ isOpen, onClose }) => {
  const {
    credentials,
    presets,
    protocols,
    systemDefault,
    securityInfo,
    cachedModels,
    cachedModelsContext,
    isCredentialsLoading,
    fetchCredentials,
    saveCredentials,
    testCredentials,
    fetchProviderModels,
    syncCachedModelsContext,
    deleteCredentials,
  } = useAiStore();

  const [isActive, setIsActive] = useState(false);
  const [preset, setPreset] = useState('openrouter');
  const [protocol, setProtocol] = useState<AiProtocol>('openai_compatible');
  const [baseUrl, setBaseUrl] = useState('');
  const [model, setModel] = useState('');
  const [apiKey, setApiKey] = useState('');
  const [showApiKey, setShowApiKey] = useState(false);

  const [modelSearch, setModelSearch] = useState('');
  const [isFetchingModels, setIsFetchingModels] = useState(false);
  const [modelsError, setModelsError] = useState<string | null>(null);
  const [isModelsListOpen, setIsModelsListOpen] = useState(false);

  const [isSaving, setIsSaving] = useState(false);
  const [isTesting, setIsTesting] = useState(false);
  const [isDeleting, setIsDeleting] = useState(false);
  const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);

  const accessContextKey = useMemo(
    () =>
      buildModelsContextKey(
        preset,
        protocol,
        baseUrl,
        apiKey,
        credentials?.key_hint,
        credentials?.has_api_key
      ),
    [preset, protocol, baseUrl, apiKey, credentials?.key_hint, credentials?.has_api_key]
  );

  const availableModels = useMemo(
    () => (cachedModelsContext === accessContextKey ? cachedModels : []),
    [cachedModels, cachedModelsContext, accessContextKey]
  );

  useEffect(() => {
    if (!isOpen) return;
    setFeedback(null);
    setApiKey('');
    setShowApiKey(false);
    setModelsError(null);
    fetchCredentials();
  }, [isOpen]);

  useEffect(() => {
    setModelSearch('');
    setModelsError(null);
    if (cachedModelsContext !== accessContextKey) {
      setIsModelsListOpen(false);
    }
  }, [accessContextKey, cachedModelsContext]);

  const filteredModels = useMemo(() => {
    const query = modelSearch.trim().toLowerCase();
    if (!query) return availableModels;
    return availableModels.filter(
      (item) =>
        item.id.toLowerCase().includes(query) ||
        item.label.toLowerCase().includes(query)
    );
  }, [availableModels, modelSearch]);

  useEffect(() => {
    if (!credentials) return;
    setIsActive(credentials.is_active);
    setPreset(credentials.preset || 'openrouter');
    setProtocol(credentials.protocol || 'openai_compatible');
    setBaseUrl(credentials.base_url || '');
    setModel(credentials.model || '');
  }, [credentials]);

  const selectedPreset = useMemo(
    () => presets.find((item) => item.id === preset) || null,
    [presets, preset]
  );

  const handleSelectPreset = (presetId: string) => {
    const found = presets.find((item) => item.id === presetId);
    setPreset(presetId);
    setFeedback(null);

    if (!found) return;

    if (presetId !== 'custom') {
      setProtocol(found.protocol);
      setBaseUrl(found.base_url || '');
      if (found.default_model) {
        setModel(found.default_model);
      }
    }
  };

  const handleProtocolChange = (nextProtocol: AiProtocol) => {
    setProtocol(nextProtocol);
    setFeedback(null);

    if (nextProtocol === 'gemini') {
      setBaseUrl('');
      if (!model.trim()) setModel('gemini-2.0-flash');
      return;
    }

    if (nextProtocol === 'anthropic' && !baseUrl.trim()) {
      setBaseUrl('https://api.anthropic.com/v1');
      if (!model.trim()) setModel('claude-3-5-haiku-20241022');
      return;
    }

    if (nextProtocol === 'openai_compatible' && !baseUrl.trim()) {
      setBaseUrl('https://api.openai.com/v1');
      if (!model.trim()) setModel('gpt-4o-mini');
    }
  };

  const handleFetchModels = async () => {
    setModelsError(null);
    setIsFetchingModels(true);
    try {
      const models = await fetchProviderModels(
        {
          preset,
          protocol,
          base_url: protocol === 'gemini' ? null : baseUrl.trim() || null,
          ...(apiKey.trim() ? { api_key: apiKey.trim() } : {}),
        },
        accessContextKey
      );
      setModelSearch('');
      if (models.length === 0) {
        setIsModelsListOpen(false);
        setModelsError('Nenhum modelo retornado pelo provedor. Você pode digitar o ID manualmente.');
      } else {
        setIsModelsListOpen(true);
      }
    } catch (err: any) {
      setIsModelsListOpen(false);
      setModelsError(extractApiError(err, 'Não foi possível listar os modelos deste provedor.'));
    } finally {
      setIsFetchingModels(false);
    }
  };

  const handleTest = async () => {
    setFeedback(null);
    setIsTesting(true);
    try {
      const result = await testCredentials({
        preset,
        protocol,
        base_url: protocol === 'gemini' ? null : baseUrl.trim() || null,
        model: model.trim(),
        ...(apiKey.trim() ? { api_key: apiKey.trim() } : {}),
      });
      setFeedback({ type: result.ok ? 'success' : 'error', message: result.message });
    } catch (err: any) {
      setFeedback({
        type: 'error',
        message: extractApiError(err, 'Falha ao testar conexão com o provedor.'),
      });
    } finally {
      setIsTesting(false);
    }
  };

  const handleSave = async (event: React.FormEvent) => {
    event.preventDefault();
    setFeedback(null);
    setIsSaving(true);
    try {
      const hadMatchingCache = cachedModelsContext === accessContextKey && cachedModels.length > 0;
      const response = await saveCredentials({
        is_active: isActive,
        preset,
        protocol,
        base_url: protocol === 'gemini' ? null : baseUrl.trim() || null,
        model: model.trim(),
        ...(apiKey.trim() ? { api_key: apiKey.trim() } : {}),
      });
      if (hadMatchingCache) {
        const nextContextKey = buildModelsContextKey(
          response.credential.preset,
          response.credential.protocol,
          response.credential.base_url || '',
          '',
          response.credential.key_hint,
          response.credential.has_api_key
        );
        syncCachedModelsContext(nextContextKey);
      }
      setApiKey('');
      setShowApiKey(false);
      setFeedback({
        type: 'success',
        message: response.message || 'Credenciais salvas com segurança.',
      });
    } catch (err: any) {
      setFeedback({
        type: 'error',
        message: extractApiError(err, 'Não foi possível salvar suas credenciais.'),
      });
    } finally {
      setIsSaving(false);
    }
  };

  const handleDelete = async () => {
    setFeedback(null);
    setIsDeleting(true);
    try {
      const response = await deleteCredentials();
      setApiKey('');
      setShowApiKey(false);
      setIsActive(false);
      setFeedback({
        type: 'success',
        message: response.message || 'Credenciais removidas.',
      });
    } catch (err: any) {
      setFeedback({
        type: 'error',
        message: extractApiError(err, 'Não foi possível remover suas credenciais.'),
      });
    } finally {
      setIsDeleting(false);
    }
  };

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title="Credenciais de IA do Modo Vibe"
      subtitle="Use a IA padrão da instância ou conecte sua própria chave (OpenAI-compatible, Anthropic ou Gemini)."
      maxWidth="lg"
    >
      <form onSubmit={handleSave} className="space-y-5">
        {/* Mode switcher */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <button
            type="button"
            onClick={() => {
              setIsActive(false);
              setFeedback(null);
            }}
            className={`p-3.5 rounded-2xl border text-left transition-all cursor-pointer ${
              !isActive
                ? 'bg-[#FFF4ED] border-[#E85D04] shadow-2xs'
                : 'bg-white border-[#E5DDD0] hover:border-[#E85D04]/40'
            }`}
          >
            <div className="flex items-center justify-between gap-2">
              <span className="font-bold text-sm font-heading text-[#212529]">Padrão do sistema</span>
              {!isActive && <Badge variant="paprika" size="sm">Ativo</Badge>}
            </div>
            <p className="text-xs text-[#495057] mt-1">
              Usa o provedor configurado no servidor
              {systemDefault ? ` (${systemDefault.provider} · ${systemDefault.model})` : ''}.
            </p>
          </button>

          <button
            type="button"
            onClick={() => {
              setIsActive(true);
              setFeedback(null);
              if (!model.trim() && selectedPreset?.default_model) {
                setModel(selectedPreset.default_model);
              }
              if (protocol !== 'gemini' && !baseUrl.trim() && selectedPreset?.base_url) {
                setBaseUrl(selectedPreset.base_url);
              }
            }}
            className={`p-3.5 rounded-2xl border text-left transition-all cursor-pointer ${
              isActive
                ? 'bg-[#FFF4ED] border-[#E85D04] shadow-2xs'
                : 'bg-white border-[#E5DDD0] hover:border-[#E85D04]/40'
            }`}
          >
            <div className="flex items-center justify-between gap-2">
              <span className="font-bold text-sm font-heading text-[#212529]">Usar minha chave</span>
              {isActive && <Badge variant="sage" size="sm">Ativo</Badge>}
            </div>
            <p className="text-xs text-[#495057] mt-1">
              Escolha um facilitador ou configure protocolo, endpoint e modelo manualmente.
            </p>
          </button>
        </div>

        {isCredentialsLoading && !credentials ? (
          <div className="py-6 text-center text-xs text-[#495057]">Carregando configurações...</div>
        ) : (
          <>
            {isActive && (
              <div className="space-y-4">
                {/* Facilitators / Presets */}
                <div className="space-y-2">
                  <div className="flex items-center justify-between gap-2">
                    <label className="text-xs sm:text-sm font-semibold text-[#343A40]">
                      Atalhos de provedor (facilitadores)
                    </label>
                    {selectedPreset?.docs_url && (
                      <a
                        href={selectedPreset.docs_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 text-xs font-medium text-[#E85D04] hover:underline"
                      >
                        Obter chave no {selectedPreset.name}
                        <ExternalLink className="w-3 h-3" />
                      </a>
                    )}
                  </div>

                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    {presets.map((item) => {
                      const active = preset === item.id;
                      return (
                        <button
                          key={item.id}
                          type="button"
                          onClick={() => handleSelectPreset(item.id)}
                          className={`px-3 py-2 rounded-xl border text-left text-xs transition-all cursor-pointer ${
                            active
                              ? 'bg-[#212529] text-white border-[#212529] font-semibold'
                              : 'bg-white text-[#343A40] border-[#E5DDD0] hover:bg-[#FDFBF7] hover:border-[#E85D04]/40'
                          }`}
                        >
                          <span className="block truncate">{item.name}</span>
                        </button>
                      );
                    })}
                  </div>

                  {selectedPreset?.description && (
                    <p className="text-xs text-[#495057]">{selectedPreset.description}</p>
                  )}
                </div>

                {/* Protocol & Model */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                  <div className="flex flex-col gap-1.5">
                    <label htmlFor="ai-protocol" className="text-xs sm:text-sm font-semibold text-[#343A40]">
                      Protocolo da API
                    </label>
                    <select
                      id="ai-protocol"
                      value={protocol}
                      onChange={(e) => handleProtocolChange(e.target.value as AiProtocol)}
                      className="w-full min-h-[44px] rounded-xl border border-[#E5DDD0] bg-white px-3.5 py-2.5 text-sm text-[#212529] focus:border-[#E85D04] focus:outline-none focus:ring-3 focus:ring-[#E85D04]/15 transition-all shadow-2xs"
                    >
                      {protocols.map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.label}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div className="w-full flex flex-col gap-1.5">
                    <div className="flex items-center justify-between gap-2">
                      <label htmlFor="ai-model-input" className="text-xs sm:text-sm font-semibold text-[#343A40]">
                        Modelo
                      </label>
                      <div className="flex items-center gap-3">
                        {availableModels.length > 0 && (
                          <button
                            type="button"
                            onClick={() => setIsModelsListOpen((prev) => !prev)}
                            className="text-xs font-medium text-[#343A40] hover:text-[#E85D04] cursor-pointer"
                          >
                            {isModelsListOpen
                              ? 'Ocultar lista'
                              : `Ver lista (${availableModels.length})`}
                          </button>
                        )}
                        <button
                          type="button"
                          onClick={handleFetchModels}
                          disabled={isFetchingModels || isSaving || isTesting}
                          className="inline-flex items-center gap-1 text-xs font-semibold text-[#E85D04] hover:text-[#DC2F02] disabled:opacity-50 cursor-pointer"
                        >
                          <RefreshCw className={`w-3 h-3 ${isFetchingModels ? 'animate-spin' : ''}`} />
                          {isFetchingModels
                            ? 'Buscando...'
                            : availableModels.length > 0
                            ? 'Atualizar'
                            : 'Buscar modelos'}
                        </button>
                      </div>
                    </div>
                    <input
                      id="ai-model-input"
                      type="text"
                      placeholder={
                        protocol === 'anthropic'
                          ? 'claude-3-5-haiku-20241022'
                          : protocol === 'gemini'
                          ? 'gemini-2.0-flash'
                          : 'openai/gpt-4o-mini'
                      }
                      value={model}
                      onChange={(e) => setModel(e.target.value)}
                      required={isActive}
                      className="w-full min-h-[44px] rounded-xl border border-[#E5DDD0] bg-white px-3.5 py-2.5 text-base sm:text-sm text-[#212529] placeholder:text-slate-400 focus:border-[#E85D04] focus:outline-none focus:ring-3 focus:ring-[#E85D04]/15 transition-all shadow-2xs"
                    />
                    <p className="text-xs text-slate-500">
                      Digite manualmente ou clique em &ldquo;Buscar modelos&rdquo;.
                    </p>
                  </div>
                </div>

                {modelsError && (
                  <p className="text-xs font-medium text-rose-600">{modelsError}</p>
                )}

                {isModelsListOpen && availableModels.length > 0 && (
                  <div className="rounded-2xl border border-[#E5DDD0] bg-[#FDFBF7] p-3 space-y-2.5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-xs font-semibold text-[#343A40]">
                        {availableModels.length} modelo(s) disponíveis
                      </span>
                      <button
                        type="button"
                        onClick={() => setIsModelsListOpen(false)}
                        className="text-xs text-slate-500 hover:text-[#212529] cursor-pointer"
                      >
                        Fechar lista
                      </button>
                    </div>

                    {availableModels.length > 8 && (
                      <div className="relative flex items-center">
                        <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 pointer-events-none" />
                        <input
                          type="text"
                          value={modelSearch}
                          onChange={(e) => setModelSearch(e.target.value)}
                          placeholder={`Filtrar entre ${availableModels.length} modelos...`}
                          className="w-full rounded-xl border border-[#E5DDD0] bg-white pl-8 pr-3 py-1.5 text-xs text-[#212529] placeholder:text-slate-400 focus:border-[#E85D04] focus:outline-none"
                        />
                      </div>
                    )}

                    <div className="max-h-48 overflow-y-auto divide-y divide-[#E5DDD0]/60 rounded-xl border border-[#E5DDD0] bg-white">
                      {filteredModels.length === 0 ? (
                        <div className="p-3 text-xs text-slate-500 text-center">
                          Nenhum modelo encontrado para &ldquo;{modelSearch}&rdquo;.
                        </div>
                      ) : (
                        filteredModels.map((item) => {
                          const isSelected = model.trim() === item.id;
                          return (
                            <button
                              key={item.id}
                              type="button"
                              onClick={() => {
                                setModel(item.id);
                                setIsModelsListOpen(false);
                              }}
                              className={`w-full px-3 py-2 text-left text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer ${
                                isSelected
                                  ? 'bg-[#FFF4ED] text-[#E85D04] font-semibold'
                                  : 'text-[#212529] hover:bg-[#FDFBF7]'
                              }`}
                            >
                              <div className="min-w-0">
                                <span className="block font-mono truncate">{item.id}</span>
                                {item.label && item.label !== item.id && (
                                  <span className="block text-[11px] text-slate-500 truncate">
                                    {item.label}
                                  </span>
                                )}
                              </div>
                              {isSelected && <Check className="w-3.5 h-3.5 shrink-0 text-[#E85D04]" />}
                            </button>
                          );
                        })
                      )}
                    </div>
                  </div>
                )}

                {/* Base URL for OpenAI-compatible & Anthropic */}
                {protocol !== 'gemini' && (
                  <Input
                    label="URL Base (Endpoint)"
                    type="url"
                    placeholder={
                      protocol === 'anthropic'
                        ? 'https://api.anthropic.com/v1'
                        : 'https://openrouter.ai/api/v1'
                    }
                    value={baseUrl}
                    onChange={(e) => setBaseUrl(e.target.value)}
                    required={isActive}
                    helperText="Editável manualmente para proxies, gateways ou provedores compatíveis (somente HTTPS)."
                  />
                )}

                {/* API Key */}
                <div className="space-y-1.5">
                  <div className="flex items-center justify-between gap-2">
                    <label htmlFor="ai-api-key" className="text-xs sm:text-sm font-semibold text-[#343A40]">
                      Chave de API (Token)
                    </label>
                    {credentials?.has_api_key && credentials.key_hint && (
                      <Badge variant="neutral" size="sm">
                        <KeyRound className="w-3 h-3" />
                        Salva: {credentials.key_hint}
                      </Badge>
                    )}
                  </div>

                  <div className="relative flex items-center">
                    <input
                      id="ai-api-key"
                      type={showApiKey ? 'text' : 'password'}
                      value={apiKey}
                      onChange={(e) => setApiKey(e.target.value)}
                      autoComplete="new-password"
                      spellCheck={false}
                      placeholder={
                        credentials?.has_api_key
                          ? 'Deixe em branco para manter a chave atual'
                          : 'Cole sua chave de API aqui'
                      }
                      className="w-full min-h-[44px] rounded-xl border border-[#E5DDD0] bg-white pl-3.5 pr-11 py-2.5 text-sm text-[#212529] placeholder:text-slate-400 focus:border-[#E85D04] focus:outline-none focus:ring-3 focus:ring-[#E85D04]/15 transition-all shadow-2xs"
                    />
                    <button
                      type="button"
                      onClick={() => setShowApiKey((prev) => !prev)}
                      className="absolute right-3 p-1 text-slate-400 hover:text-[#212529] cursor-pointer"
                      aria-label={showApiKey ? 'Ocultar chave' : 'Mostrar chave'}
                    >
                      {showApiKey ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                    </button>
                  </div>

                  {credentials?.last_verified_at && (
                    <p className="text-[11px] text-[#2D6A4F]">
                      Última verificação bem-sucedida:{' '}
                      {new Date(credentials.last_verified_at).toLocaleString('pt-BR')}
                    </p>
                  )}
                </div>
              </div>
            )}

            {/* Security guarantee card */}
            <div className="rounded-2xl border border-[#74C69D]/50 bg-[#D8F3DC]/35 p-4 space-y-2">
              <div className="flex items-center gap-2 text-[#1B4332] font-bold text-xs sm:text-sm font-heading">
                <ShieldCheck className="w-4 h-4 text-[#2D6A4F] shrink-0" />
                <span>Como protegemos seu token (código aberto e auditável)</span>
              </div>
              <ul className="text-xs text-[#1B4332]/90 space-y-1 leading-relaxed list-disc pl-5">
                <li>
                  <strong>Criptografia em repouso:</strong> a chave é cifrada no servidor com{' '}
                  <code className="font-mono text-[11px]">{securityInfo?.cipher || 'AES-256-CBC'}</code> + assinatura HMAC antes de ser gravada no banco.
                </li>
                <li>
                  <strong>Nunca volta ao navegador:</strong> a API nunca devolve o segredo descriptografado — apenas a máscara parcial (<code className="font-mono text-[11px]">key_hint</code>).
                </li>
                <li>
                  <strong>Isolamento e anti-SSRF:</strong> credenciais vinculadas exclusivamente ao seu usuário, sem registro em logs, com bloqueio de IPs internos e exigência de HTTPS.
                </li>
              </ul>
            </div>

            {feedback && (
              <div
                role={feedback.type === 'error' ? 'alert' : 'status'}
                className={`p-3.5 rounded-xl border text-xs sm:text-sm font-medium flex items-start gap-2 ${
                  feedback.type === 'success'
                    ? 'bg-[#D8F3DC]/80 border-[#74C69D]/50 text-[#1B4332]'
                    : 'bg-rose-50 border-rose-200 text-rose-700'
                }`}
              >
                {feedback.type === 'success' ? (
                  <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5 text-[#2D6A4F]" />
                ) : (
                  <AlertCircle className="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
                )}
                <span>{feedback.message}</span>
              </div>
            )}

            {/* Footer actions */}
            <div className="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2.5 pt-2 border-t border-[#E5DDD0]/70">
              <div>
                {credentials?.has_api_key && (
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={handleDelete}
                    isLoading={isDeleting}
                    disabled={isSaving || isTesting}
                    className="text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                    leftIcon={<Trash2 className="w-4 h-4" />}
                  >
                    Remover chave salva
                  </Button>
                )}
              </div>

              <div className="flex flex-wrap items-center justify-end gap-2">
                {isActive && (
                  <Button
                    type="button"
                    variant="outline"
                    size="md"
                    onClick={handleTest}
                    isLoading={isTesting}
                    disabled={isSaving || isDeleting}
                    leftIcon={<PlugZap className="w-4 h-4" />}
                  >
                    Testar conexão
                  </Button>
                )}

                <Button
                  type="submit"
                  variant="primary"
                  size="md"
                  isLoading={isSaving}
                  disabled={isTesting || isDeleting}
                  leftIcon={<Lock className="w-4 h-4" />}
                >
                  Salvar configuração
                </Button>
              </div>
            </div>
          </>
        )}
      </form>
    </Modal>
  );
};
