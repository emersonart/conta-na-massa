import { create } from 'zustand';
import { apiClient } from '../api/client';
import type {
  AiCredentialSettings,
  AiCredentialsPayload,
  AiCredentialsResponse,
  AiMessage,
  AiModelOption,
  AiPresetOption,
  AiProtocol,
  AiProtocolOption,
  AiRuntimeInfo,
  AiSecurityInfo,
  AiUserProfile,
} from '../types';
import { useIngredientStore } from './ingredientStore';
import { useRecipeStore } from './recipeStore';
import { trackEvent } from '../analytics/umami';

const API_BASE = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api/v1';
const CHAT_TIMEOUT_MS = 185000;

let activeAbortController: AbortController | null = null;
let activeAbortReason: 'user' | 'timeout' | null = null;

interface AiState {
  messages: AiMessage[];
  sessions: { session_id: string; title: string; updated_at: string }[];
  sessionId: string;
  userProfile: AiUserProfile | null;
  activeProvider: string;
  aiRuntime: AiRuntimeInfo | null;
  credentials: AiCredentialSettings | null;
  presets: AiPresetOption[];
  protocols: AiProtocolOption[];
  systemDefault: { provider: string; model: string } | null;
  securityInfo: AiSecurityInfo | null;
  cachedModels: AiModelOption[];
  cachedModelsContext: string | null;
  isCredentialsLoading: boolean;
  isHistoryLoading: boolean;
  isSendingMessage: boolean;
  isLoading: boolean;
  error: string | null;
  sendMessage: (message: string) => Promise<void>;
  cancelMessage: () => void;
  fetchHistory: () => Promise<void>;
  fetchSessions: () => Promise<void>;
  loadSession: (sessionId: string) => Promise<void>;
  startNewSession: () => void;
  clearHistory: () => Promise<void>;
  fetchCredentials: () => Promise<AiCredentialsResponse | null>;
  saveCredentials: (payload: AiCredentialsPayload) => Promise<AiCredentialsResponse>;
  testCredentials: (payload: Omit<AiCredentialsPayload, 'is_active'>) => Promise<{ ok: boolean; message: string }>;
  fetchProviderModels: (
    payload: {
      preset: string;
      protocol: AiProtocol;
      base_url: string | null;
      api_key?: string;
    },
    contextKey: string
  ) => Promise<AiModelOption[]>;
  syncCachedModelsContext: (contextKey: string) => void;
  clearCachedModels: () => void;
  deleteCredentials: () => Promise<AiCredentialsResponse>;
  stats: any | null;
  fetchStats: () => Promise<void>;
}

export const useAiStore = create<AiState>((set, get) => ({
  messages: [],
  sessions: [],
  sessionId: crypto.randomUUID(),
  userProfile: null,
  activeProvider: 'gemini',
  aiRuntime: null,
  credentials: null,
  presets: [],
  protocols: [],
  systemDefault: null,
  securityInfo: null,
  cachedModels: [],
  cachedModelsContext: null,
  isCredentialsLoading: false,
  isHistoryLoading: false,
  isSendingMessage: false,
  isLoading: false,
  error: null,
  stats: null,

  fetchStats: async () => {
    try {
      const response = await apiClient.get('/ai/usage/stats');
      set({ stats: response.data });
    } catch (err) {
      console.error('Failed to fetch AI usage stats', err);
    }
  },

  fetchHistory: async () => {
    set({ isHistoryLoading: true, error: null });
    try {
      const response = await apiClient.get('/ai/history', {
        params: { session_id: get().sessionId },
      });
      set({
        messages: response.data.messages || [],
        userProfile: response.data.user_profile || null,
        activeProvider: response.data.active_provider || 'gemini',
        aiRuntime: response.data.ai_runtime || null,
        isHistoryLoading: false,
      });
    } catch (err: any) {
      set({
        error: err.response?.data?.message || 'Erro ao carregar histórico.',
        isHistoryLoading: false,
      });
    }
  },

  fetchSessions: async () => {
    try {
      const response = await apiClient.get('/ai/sessions');
      set({ sessions: response.data.sessions || [] });
    } catch (err) {
      console.error('Failed to fetch sessions', err);
    }
  },

  loadSession: async (sessionId: string) => {
    localStorage.setItem('vibe_chat_session_id', sessionId);
    set({ sessionId, messages: [] });
    await get().fetchHistory();
  },

  startNewSession: () => {
    const newSessionId = crypto.randomUUID();
    localStorage.setItem('vibe_chat_session_id', newSessionId);
    set({ sessionId: newSessionId, messages: [] });
    trackEvent('ai_assistant_session_started');
  },

  cancelMessage: () => {
    if (activeAbortController) {
      activeAbortReason = 'user';
      activeAbortController.abort();
      activeAbortController = null;
    }
    set({ isSendingMessage: false, isLoading: false });
  },

  sendMessage: async (message) => {
    if (activeAbortController) {
      activeAbortReason = 'user';
      activeAbortController.abort();
    }

    const controller = new AbortController();
    activeAbortController = controller;
    activeAbortReason = null;

    const timeoutId = window.setTimeout(() => {
      if (activeAbortController === controller) {
        activeAbortReason = 'timeout';
        controller.abort();
      }
    }, CHAT_TIMEOUT_MS);

    set({ isSendingMessage: true, isLoading: true, error: null });

    const userMsg: AiMessage = {
      role: 'user',
      content: message,
      created_at: new Date().toISOString(),
    };

    const initialAssistantMsg: AiMessage = {
      role: 'assistant',
      content: '',
      actions_executed: [],
      created_at: new Date().toISOString(),
    };

    set({ messages: [...get().messages, userMsg, initialAssistantMsg] });

    try {
      const token = localStorage.getItem('conta_na_massa_token');
      const response = await fetch(`${API_BASE}/ai/chat`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'text/event-stream',
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
        signal: controller.signal,
        body: JSON.stringify({
          message,
          session_id: get().sessionId,
        }),
      });

      if (!response.ok) {
        const errJson = await response.json().catch(() => null);
        const safeMessage = typeof errJson?.message === 'string' && errJson.message.trim()
          ? errJson.message.trim()
          : 'Houve um problema interno ao processar sua solicitação. Tente novamente em alguns instantes.';
        throw Object.assign(new Error(safeMessage), { isSafeServerMessage: true });
      }

      if (!response.body) {
        throw Object.assign(new Error('Seu navegador não suporta streaming de respostas.'), { isSafeServerMessage: true });
      }

      const reader = response.body.getReader();
      const decoder = new TextDecoder('utf-8');
      let buffer = '';

      while (true) {
        const { done, value } = await reader.read();
        if (done) break;

        buffer += decoder.decode(value, { stream: true });
        const events = buffer.split(/\r?\n\r?\n/);
        buffer = events.pop() || '';

        for (const rawEvent of events) {
          if (!rawEvent.trim()) continue;

          let eventName = 'message';
          let eventData = '';

          const lines = rawEvent.split(/\r?\n/);
          for (const line of lines) {
            const trimmed = line.trim();
            if (trimmed.startsWith('event:')) {
              eventName = trimmed.substring(6).trim();
            } else if (trimmed.startsWith('data:')) {
              const val = trimmed.substring(5).trim();
              eventData = eventData ? eventData + '\n' + val : val;
            }
          }

          if (!eventData) continue;

          try {
            const parsedData = JSON.parse(eventData);

            if (eventName === 'chunk') {
              const incomingText = parsedData.text || '';
              set((state) => {
                const updated = [...state.messages];
                const lastIdx = updated.length - 1;
                if (lastIdx >= 0 && updated[lastIdx].role === 'assistant') {
                  updated[lastIdx] = {
                    ...updated[lastIdx],
                    content: updated[lastIdx].content + incomingText,
                  };
                }
                return { messages: updated };
              });
            } else if (eventName === 'action') {
              const action = parsedData.action;
              set((state) => {
                const updated = [...state.messages];
                const lastIdx = updated.length - 1;
                if (lastIdx >= 0 && updated[lastIdx].role === 'assistant') {
                  const existingActions = updated[lastIdx].actions_executed || [];
                  updated[lastIdx] = {
                    ...updated[lastIdx],
                    actions_executed: [...existingActions, action],
                  };
                }
                return { messages: updated };
              });

              // Refresh stores when database changes occur
              useIngredientStore.getState().fetchIngredients();
              useRecipeStore.getState().fetchRecipes();
              trackEvent('ai_assistant_tool_executed', {
                tool: action?.tool || action?.name || 'unknown',
              });
            } else if (eventName === 'done') {
              if (parsedData.session_id) {
                localStorage.setItem('vibe_chat_session_id', parsedData.session_id);
                set({ sessionId: parsedData.session_id });
              }
              if (parsedData.user_profile) {
                set({ userProfile: parsedData.user_profile });
              }
              trackEvent('ai_assistant_message_sent', {
                provider: get().activeProvider,
              });
              // Refresh sessions list after a message is completed
              get().fetchSessions();
            }
          } catch (e) {
            // Ignore malformed JSON in partial SSE chunks
          }
        }
      }

      set({ isSendingMessage: false, isLoading: false });
    } catch (err: any) {
      const isAbort = err?.name === 'AbortError' || controller.signal.aborted;
      const reason = activeAbortReason;

      const friendlyMessage = isAbort && reason === 'user'
        ? 'Resposta cancelada pelo usuário.'
        : isAbort && reason === 'timeout'
        ? 'O provedor de IA demorou mais que o esperado para responder. Tente novamente em alguns instantes.'
        : err?.isSafeServerMessage && err?.message
        ? err.message
        : 'Houve um problema interno ao se comunicar com o servidor. Tente novamente em alguns instantes.';

      const displayText = isAbort && reason === 'user'
        ? friendlyMessage
        : '⚠️ ' + friendlyMessage;

      set((state) => {
        const updated = [...state.messages];
        const lastIdx = updated.length - 1;
        if (lastIdx >= 0 && updated[lastIdx].role === 'assistant') {
          updated[lastIdx] = {
            ...updated[lastIdx],
            content: updated[lastIdx].content ? updated[lastIdx].content + '\n\n' + displayText : displayText,
          };
        }
        return {
          messages: updated,
          isSendingMessage: false,
          isLoading: false,
          error: isAbort && reason === 'user' ? null : friendlyMessage,
        };
      });
    } finally {
      window.clearTimeout(timeoutId);
      if (activeAbortController === controller) {
        activeAbortController = null;
        activeAbortReason = null;
      }
    }
  },

  clearHistory: async () => {
    try {
      await apiClient.delete('/ai/history', {
        params: { session_id: get().sessionId },
      });
      get().startNewSession();
      get().fetchSessions();
      trackEvent('ai_assistant_history_cleared');
    } catch (e) {
      // ignore
    }
  },

  fetchCredentials: async () => {
    set({ isCredentialsLoading: true });
    try {
      const response = await apiClient.get<AiCredentialsResponse>('/ai/credentials');
      const data = response.data;
      set({
        credentials: data.credential,
        presets: data.presets,
        protocols: data.protocols,
        systemDefault: data.system_default,
        aiRuntime: data.ai_runtime,
        activeProvider: data.ai_runtime?.provider || get().activeProvider,
        securityInfo: data.security,
        isCredentialsLoading: false,
      });
      return data;
    } catch {
      set({ isCredentialsLoading: false });
      return null;
    }
  },

  saveCredentials: async (payload) => {
    const response = await apiClient.put<AiCredentialsResponse>('/ai/credentials', payload);
    const data = response.data;
    set({
      credentials: data.credential,
      presets: data.presets,
      protocols: data.protocols,
      systemDefault: data.system_default,
      aiRuntime: data.ai_runtime,
      activeProvider: data.ai_runtime?.provider || get().activeProvider,
      securityInfo: data.security,
    });
    return data;
  },

  testCredentials: async (payload) => {
    const response = await apiClient.post<{ ok: boolean; message: string; ai_runtime?: AiRuntimeInfo }>(
      '/ai/credentials/test',
      payload
    );
    if (response.data.ai_runtime) {
      set({
        aiRuntime: response.data.ai_runtime,
        activeProvider: response.data.ai_runtime.provider,
      });
    }
    return {
      ok: response.data.ok,
      message: response.data.message,
    };
  },

  fetchProviderModels: async (payload, contextKey) => {
    const response = await apiClient.post<{ models: AiModelOption[]; total: number }>(
      '/ai/credentials/models',
      payload
    );
    const models = response.data.models || [];
    set({
      cachedModels: models,
      cachedModelsContext: contextKey,
    });
    return models;
  },

  syncCachedModelsContext: (contextKey) => {
    set({ cachedModelsContext: contextKey });
  },

  clearCachedModels: () => {
    set({ cachedModels: [], cachedModelsContext: null });
  },

  deleteCredentials: async () => {
    const response = await apiClient.delete<AiCredentialsResponse>('/ai/credentials');
    const data = response.data;
    set({
      credentials: data.credential,
      presets: data.presets,
      protocols: data.protocols,
      systemDefault: data.system_default,
      aiRuntime: data.ai_runtime,
      activeProvider: data.ai_runtime?.provider || get().activeProvider,
      securityInfo: data.security,
      cachedModels: [],
      cachedModelsContext: null,
    });
    return data;
  },
}));
