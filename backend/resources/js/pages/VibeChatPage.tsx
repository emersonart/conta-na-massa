import React, { useState, useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { useAiStore } from '../stores/aiStore';
import { useCatalogStore } from '../stores/catalogStore';
import { Button } from '../components/ui/Button';
import { Badge } from '../components/ui/Badge';
import { AiCredentialsModal } from '../components/vibe/AiCredentialsModal';
import {
  Send,
  Trash2,
  User as UserIcon,
  AlertTriangle,
  CheckCircle2,
  Menu,
  Plus,
  MessageSquare,
  ChefHat,
  KeyRound,
  X,
  Clock,
  ArrowRight,
  PlusCircle,
} from 'lucide-react';

export const VibeChatPage: React.FC = () => {
  const {
    messages,
    sessions,
    sessionId,
    aiRuntime,
    isSendingMessage,
    sendMessage,
    cancelMessage,
    fetchHistory,
    fetchSessions,
    fetchCredentials,
    loadSession,
    startNewSession,
    clearHistory,
    fetchStats,
  } = useAiStore();

  const navigate = useNavigate();
  const [inputMessage, setInputMessage] = useState('');
  const [isSidebarOpen, setIsSidebarOpen] = useState(false);
  const [importingCatalogId, setImportingCatalogId] = useState<string | null>(null);
  const [importedByCatalogId, setImportedByCatalogId] = useState<Record<string, string>>({});
  const [isCredentialsOpen, setIsCredentialsOpen] = useState(false);
  const [waitingSeconds, setWaitingSeconds] = useState(0);
  const messagesEndRef = useRef<HTMLDivElement>(null);

  const handleQuickImportCatalog = async (catalogRecipeId: string) => {
    if (importingCatalogId) return;
    setImportingCatalogId(catalogRecipeId);
    const res = await useCatalogStore.getState().importCatalogRecipe(catalogRecipeId);
    setImportingCatalogId(null);
    if (res?.recipe?.id) {
      setImportedByCatalogId((prev) => ({ ...prev, [catalogRecipeId]: res.recipe.id }));
    }
  };

  const lastMessage = messages[messages.length - 1];
  const isStreamingFirstToken =
    isSendingMessage && lastMessage && lastMessage.role === 'assistant' && !lastMessage.content;

  useEffect(() => {
    if (!isStreamingFirstToken) {
      setWaitingSeconds(0);
      return;
    }

    const timer = window.setInterval(() => {
      setWaitingSeconds((prev) => prev + 1);
    }, 1000);

    return () => window.clearInterval(timer);
  }, [isStreamingFirstToken]);

  const waitingStatusText =
    waitingSeconds >= 60
      ? 'Seguimos aguardando o provedor responder. Você pode aguardar ou cancelar e tentar novamente.'
      : waitingSeconds >= 25
      ? 'Ainda aguardando resposta do modelo (modelos gratuitos ou congestionados podem demorar mais)...'
      : waitingSeconds >= 10
      ? 'O provedor está demorando um pouco mais que o esperado...'
      : 'Calculando e preparando resposta...';

  useEffect(() => {
    fetchSessions();
    fetchHistory();
    fetchStats();
    fetchCredentials();
  }, [sessionId]);

  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages, isSendingMessage]);

  const handleSend = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!inputMessage.trim() || isSendingMessage) return;

    const msg = inputMessage;
    setInputMessage('');
    await sendMessage(msg);
  };

  const handleChipClick = async (prompt: string) => {
    if (isSendingMessage) return;
    setInputMessage('');
    await sendMessage(prompt);
  };

  const promptChips = [
    { title: 'Sugerir Receita Lucrativa', text: 'Me sugira 3 doces fáceis de alta margem e venda rápida para fazer hoje.' },
    { title: 'Cadastrar Insumos', text: 'Comprei 1kg de Leite Ninho por R$ 38,50 e 1L de leite integral por R$ 5,20. Cadastre na minha despensa.' },
    { title: 'Criar Ficha Técnica', text: 'Quero cadastrar um Bolo de Cenoura: 300g de farinha, 200g de açúcar, 3 ovos. Rende 12 fatias e leva 45 minutos.' },
    { title: 'Margem Delivery vs Balcão', text: 'Qual a margem de lucro recomendada para doces e bolos no balcão comparado ao delivery?' },
  ];

  return (
    <div className="flex h-[calc(100vh-8rem)] max-w-6xl mx-auto animate-fadeIn relative gap-4">
      {/* Mobile Sidebar Overlay */}
      {isSidebarOpen && (
        <div
          className="fixed inset-0 bg-slate-900/40 z-40 md:hidden backdrop-blur-xs"
          onClick={() => setIsSidebarOpen(false)}
        />
      )}

      {/* Sidebar */}
      <div
        className={`
        fixed md:static inset-y-0 left-0 z-50 md:z-auto
        w-68 bg-white md:bg-white rounded-2xl border border-[#E5DDD0]
        transform transition-transform duration-300 ease-in-out flex flex-col shadow-warm md:shadow-warm
        ${isSidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'}
      `}
      >
        <div className="p-4 flex items-center justify-between md:hidden border-b border-[#E5DDD0]">
          <span className="font-bold font-heading text-[#212529]">Histórico de Consultas</span>
          <button onClick={() => setIsSidebarOpen(false)} className="text-[#495057] p-1">
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="p-3.5">
          <Button
            variant="primary"
            className="w-full justify-center shadow-warm"
            onClick={() => {
              startNewSession();
              setIsSidebarOpen(false);
            }}
            leftIcon={<Plus className="w-4 h-4" />}
          >
            Nova Consulta
          </Button>
        </div>

        <div className="flex-1 overflow-y-auto px-2 space-y-1 pb-4">
          <div className="text-[10px] font-bold text-slate-400 px-3 py-1.5 mt-1 font-heading uppercase tracking-wider">
            Conversas Anteriores
          </div>
          {sessions.length === 0 && (
            <div className="text-xs text-[#495057] px-3 py-2 italic">Nenhum histórico recente.</div>
          )}
          {sessions.map((session) => (
            <button
              key={session.session_id}
              onClick={() => {
                loadSession(session.session_id);
                setIsSidebarOpen(false);
              }}
              className={`w-full text-left px-3 py-2.5 rounded-xl text-xs sm:text-sm transition-all flex items-center gap-2 truncate cursor-pointer ${
                sessionId === session.session_id
                  ? 'bg-[#FFF4ED] text-[#E85D04] font-semibold border-l-2 border-[#E85D04]'
                  : 'text-[#495057] hover:bg-[#F8F6F0] hover:text-[#212529]'
              }`}
              title={session.title}
            >
              <MessageSquare
                className={`w-3.5 h-3.5 shrink-0 ${
                  sessionId === session.session_id ? 'text-[#E85D04]' : 'text-slate-400'
                }`}
              />
              <span className="truncate block leading-tight">{session.title}</span>
            </button>
          ))}
        </div>
      </div>

      {/* Main Chat Area */}
      <div className="flex-1 flex flex-col min-w-0 bg-[#FDFBF7] rounded-2xl border border-[#E5DDD0] overflow-hidden shadow-warm">
        {/* Top Bar */}
        <div className="flex items-center justify-between px-4 sm:px-6 py-3.5 border-b border-[#E5DDD0] bg-white gap-2 shrink-0">
          <div className="flex items-center gap-3">
            <button
              className="md:hidden p-1.5 -ml-1 text-[#495057] hover:bg-slate-100 rounded-lg cursor-pointer"
              onClick={() => setIsSidebarOpen(true)}
              aria-label="Abrir histórico"
            >
              <Menu className="w-5 h-5" />
            </button>
            <div className="w-9 h-9 rounded-xl bg-[#2D6A4F] flex items-center justify-center text-white shadow-2xs shrink-0">
              <ChefHat className="w-5 h-5" />
            </div>
            <div className="min-w-0">
              <div className="flex items-center gap-2">
                <h2 className="text-sm sm:text-base font-bold font-heading text-[#212529] leading-tight truncate">
                  Assistente de Fichas & Custos
                </h2>
              </div>
              <span className="text-[11px] text-[#495057] block leading-tight">
                Cálculo de rendimento, conversão de unidades e fichas técnicas
              </span>
            </div>
          </div>

          <div className="flex items-center gap-1.5 shrink-0">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setIsCredentialsOpen(true)}
              className="text-xs px-2.5"
              title="Configurar provedor e chave de IA"
              leftIcon={<KeyRound className="w-3.5 h-3.5 text-[#E85D04]" />}
            >
              <span className="hidden sm:inline">
                {aiRuntime?.source === 'user'
                  ? `Minha IA · ${aiRuntime.provider}`
                  : 'IA padrão'}
              </span>
              <span className="sm:hidden">IA</span>
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => clearHistory()}
              className="text-[#495057] hover:text-rose-600 px-2"
              title="Limpar Conversa Atual"
              leftIcon={<Trash2 className="w-4 h-4" />}
            />
          </div>
        </div>

        {/* Messages Scroll Area */}
        <div className="flex-1 overflow-y-auto p-4 sm:p-5 space-y-4">
          {messages.length === 0 ? (
            <div className="min-h-full flex flex-col items-center justify-center text-center max-w-lg mx-auto py-8 space-y-4">
              <div className="w-12 h-12 rounded-2xl bg-[#F0EAE1] text-[#E85D04] flex items-center justify-center">
                <ChefHat className="w-6 h-6" />
              </div>
              <div className="space-y-1">
                <h3 className="text-lg font-bold font-heading text-[#212529]">
                  O que você quer calcular?
                </h3>
                <p className="text-xs sm:text-sm text-[#495057] leading-relaxed">
                  Descreva uma compra para atualizar a despensa ou informe os ingredientes e o rendimento da receita.
                </p>
              </div>

              {/* Quick Action Chips */}
              <div className="w-full space-y-2 text-left pt-2">
                <span className="text-xs font-semibold text-[#495057] flex items-center gap-1.5 font-heading uppercase tracking-wider">
                  Sugestões práticas de cálculo
                </span>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                  {promptChips.map((chip, idx) => (
                    <button
                      key={idx}
                      onClick={() => handleChipClick(chip.text)}
                      className="p-3.5 rounded-2xl bg-white border border-[#E5DDD0] text-left text-xs hover:border-[#E85D04]/70 hover:bg-[#FFF4ED]/40 transition-all cursor-pointer shadow-warm group"
                    >
                      <span className="font-bold text-[#212529] block group-hover:text-[#E85D04] transition-colors font-heading text-sm">
                        {chip.title}
                      </span>
                      <span className="text-[#495057] line-clamp-2 mt-1 leading-relaxed">{chip.text}</span>
                    </button>
                  ))}
                </div>
              </div>
            </div>
          ) : (
            messages.map((msg, index) => {
              const isUser = msg.role === 'user';
              const isLastAssistant = !isUser && index === messages.length - 1 && isSendingMessage;

              if (!isUser && !msg.content && !isLastAssistant) {
                return null;
              }

              return (
                <div
                  key={index}
                  className={`flex gap-3 items-start ${isUser ? 'justify-end' : 'justify-start'}`}
                >
                  {!isUser && (
                    <div className="w-8 h-8 rounded-xl bg-[#2D6A4F] text-white flex items-center justify-center shrink-0 mt-0.5 shadow-2xs">
                      <ChefHat className="w-4 h-4" />
                    </div>
                  )}

                  <div
                    className={`max-w-[88%] sm:max-w-[78%] p-4 rounded-2xl text-xs sm:text-sm leading-relaxed shadow-warm ${
                      isUser
                        ? 'bg-[#E85D04] text-white rounded-tr-xs'
                        : msg.is_flagged
                        ? 'bg-rose-50 border border-rose-200 text-rose-900 rounded-tl-xs'
                        : 'bg-white border border-[#E5DDD0] text-[#212529] rounded-tl-xs'
                    }`}
                  >
                    {msg.is_flagged && (
                      <div className="flex items-center gap-1.5 text-rose-600 font-bold text-xs mb-2">
                        <AlertTriangle className="w-3.5 h-3.5" /> Aviso de Conformidade
                      </div>
                    )}

                    {msg.actions_executed && msg.actions_executed.length > 0 && (
                      <div className="mb-3 space-y-1.5 border-b border-[#E5DDD0]/70 pb-2.5">
                        {msg.actions_executed.map((action, aIdx) => {
                          if (action.type === 'search_catalog_recipes') {
                            const foundRecipes = Array.isArray(action.recipes) ? action.recipes : [];
                            if (foundRecipes.length === 0) {
                              return (
                                <div
                                  key={aIdx}
                                  className="flex items-center gap-2 p-2 rounded-xl border text-xs font-medium bg-amber-50 border-amber-200 text-amber-800"
                                >
                                  <AlertTriangle className="w-4 h-4 shrink-0 text-amber-500" />
                                  <span>Nenhuma receita encontrada no catálogo para os filtros informados.</span>
                                </div>
                              );
                            }

                            return (
                              <div key={aIdx} className="space-y-2">
                                <div className="text-[11px] font-bold text-[#2D6A4F] uppercase tracking-wider font-heading">
                                  Sugestões do Catálogo ({foundRecipes.length})
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                  {foundRecipes.map((catRecipe: any) => {
                                    const importedId = importedByCatalogId[catRecipe.id];
                                    const isImportingThis = importingCatalogId === catRecipe.id;
                                    return (
                                      <div
                                        key={catRecipe.id}
                                        className="p-3 rounded-xl bg-[#FDFBF7] border border-[#E5DDD0] space-y-2 flex flex-col justify-between"
                                      >
                                        <div className="space-y-1.5">
                                          <div className="flex items-center justify-between gap-1 text-[10px] text-[#495057]">
                                            <span className="font-semibold text-[#E85D04] truncate">
                                              {catRecipe.category}
                                            </span>
                                            <span className="flex items-center gap-0.5 shrink-0 tabular-nums">
                                              <Clock className="w-3 h-3" /> {catRecipe.prep_time_minutes} min
                                            </span>
                                          </div>
                                          <h4 className="font-bold text-xs sm:text-sm text-[#212529] font-heading leading-snug">
                                            {catRecipe.title}
                                          </h4>
                                          <p className="text-[11px] text-[#495057] tabular-nums">
                                            Rende {catRecipe.yield_quantity} {catRecipe.yield_unit} •{' '}
                                            <strong className="text-[#2D6A4F]">
                                              {catRecipe.matched_pantry_count}/{catRecipe.total_ingredients} na despensa
                                            </strong>
                                          </p>
                                          {Array.isArray(catRecipe.vibe_tags) && catRecipe.vibe_tags.length > 0 && (
                                            <div className="flex flex-wrap gap-1">
                                              {catRecipe.vibe_tags.slice(0, 3).map((tag: string) => (
                                                <Badge key={tag} variant="neutral" size="sm">
                                                  {tag}
                                                </Badge>
                                              ))}
                                            </div>
                                          )}
                                        </div>
                                        <div className="pt-1">
                                          {importedId ? (
                                            <Button
                                              type="button"
                                              variant="secondary"
                                              size="sm"
                                              className="w-full justify-center text-xs"
                                              onClick={() => navigate(`/recipes/${importedId}`)}
                                              rightIcon={<ArrowRight className="w-3.5 h-3.5" />}
                                            >
                                              Abrir Ficha
                                            </Button>
                                          ) : (
                                            <Button
                                              type="button"
                                              variant="primary"
                                              size="sm"
                                              isLoading={isImportingThis}
                                              className="w-full justify-center text-xs"
                                              onClick={() => handleQuickImportCatalog(catRecipe.id)}
                                              leftIcon={<PlusCircle className="w-3.5 h-3.5" />}
                                            >
                                              Importar Ficha
                                            </Button>
                                          )}
                                        </div>
                                      </div>
                                    );
                                  })}
                                </div>
                              </div>
                            );
                          }

                          if (action.type === 'import_catalog_recipe') {
                            return (
                              <div
                                key={aIdx}
                                className={`flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl border text-xs font-medium ${
                                  action.status === 'imported'
                                    ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                    : 'bg-amber-50 border-amber-200 text-amber-800'
                                }`}
                              >
                                <div className="flex items-center gap-2">
                                  <CheckCircle2
                                    className={`w-4 h-4 shrink-0 ${
                                      action.status === 'imported' ? 'text-emerald-600' : 'text-amber-500'
                                    }`}
                                  />
                                  <span>
                                    {action.status === 'imported' ? (
                                      <>
                                        Receita importada: <strong>{action.name}</strong> ({action.reused_ingredients_count} insumo(s) da despensa, {action.created_ingredients_count} novo(s))
                                      </>
                                    ) : (
                                      <>Receita do catálogo não encontrada.</>
                                    )}
                                  </span>
                                </div>
                                {action.status === 'imported' && action.recipe_id && (
                                  <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    onClick={() => navigate(`/recipes/${action.recipe_id}`)}
                                    rightIcon={<ArrowRight className="w-3.5 h-3.5" />}
                                  >
                                    Abrir Ficha Técnica
                                  </Button>
                                )}
                              </div>
                            );
                          }

                          const isDelete = action.type === 'delete_ingredient' || action.type === 'delete_recipe';
                          const isDedupe = action.type === 'deduplicate_ingredient';
                          const isNotFound = action.status === 'not_found';
                          const colorClass = isDedupe
                            ? action.status === 'deduplicated'
                              ? 'bg-rose-50 border-rose-200 text-rose-800'
                              : 'bg-amber-50 border-amber-200 text-amber-800'
                            : isDelete
                            ? isNotFound
                              ? 'bg-amber-50 border-amber-200 text-amber-800'
                              : 'bg-rose-50 border-rose-200 text-rose-800'
                            : 'bg-emerald-50 border-emerald-200 text-emerald-800';
                          const iconClass =
                            isDedupe || isDelete
                              ? isNotFound
                                ? 'text-amber-500'
                                : 'text-rose-500'
                              : 'text-emerald-600';

                          return (
                            <div
                              key={aIdx}
                              className={`flex items-center gap-2 p-2 rounded-xl border text-xs font-medium ${colorClass}`}
                            >
                              <CheckCircle2 className={`w-4 h-4 shrink-0 ${iconClass}`} />
                              <span>
                                {action.type === 'create_ingredient' && (
                                  <>
                                    Ingrediente cadastrado na despensa: <strong>{action.name}</strong> (R$ {Number(action.cost_per_unit_brl || 0).toFixed(2)}/{action.unit || 'un'})
                                  </>
                                )}
                                {action.type === 'create_recipe' && (
                                  <>
                                    Ficha técnica salva: <strong>{action.name}</strong> ({action.yield_quantity} {action.yield_unit})
                                  </>
                                )}
                                {action.type === 'update_cost_settings' && (
                                  <>Parâmetros financeiros atualizados com sucesso.</>
                                )}
                                {action.type === 'delete_ingredient' && (
                                  <>
                                    {action.status === 'deleted' ? (
                                      <>Ingrediente excluído: <strong>{action.name}</strong></>
                                    ) : (
                                      <>Ingrediente não encontrado: <strong>{action.name}</strong></>
                                    )}
                                  </>
                                )}
                                {action.type === 'delete_recipe' && (
                                  <>
                                    {action.status === 'deleted' ? (
                                      <>Receita excluída: <strong>{action.name}</strong></>
                                    ) : (
                                      <>Receita não encontrada: <strong>{action.name}</strong></>
                                    )}
                                  </>
                                )}
                                {action.type === 'deduplicate_ingredient' && (
                                  <>
                                    {action.status === 'deduplicated' ? (
                                      <>Duplicatas removidas: <strong>{action.name}</strong> — {action.deleted} excluído(s), 1 mantido</>
                                    ) : action.status === 'no_duplicates' ? (
                                      <>Sem duplicatas: <strong>{action.name}</strong></>
                                    ) : (
                                      <>Ingrediente não encontrado: <strong>{action.name}</strong></>
                                    )}
                                  </>
                                )}
                                {action.type === 'convert_culinary_measure' && (
                                  <>
                                    {action.status === 'converted' ? (
                                      <>Medida convertida ({action.ingredient_name}): <strong>{action.dual_display}</strong></>
                                    ) : (
                                      <>Conversão de medida ({action.ingredient_name}): não foi possível interpretar</>
                                    )}
                                  </>
                                )}
                              </span>
                            </div>
                          );
                        })}
                      </div>
                    )}

                    {isUser ? (
                      <div className="whitespace-pre-wrap">{msg.content}</div>
                    ) : (
                      <div className="prose prose-sm max-w-none text-[#212529] prose-p:my-1 prose-headings:my-2 prose-ul:my-1 prose-li:my-0.5 prose-strong:text-[#212529] prose-strong:font-bold">
                        <ReactMarkdown remarkPlugins={[remarkGfm]}>
                          {msg.content}
                        </ReactMarkdown>
                        {isLastAssistant && (
                          <span className="inline-block w-2 h-4 ml-1 bg-[#E85D04] animate-pulse align-middle" />
                        )}
                      </div>
                    )}

                    <span
                      className={`block text-[10px] mt-2 ${
                        isUser ? 'text-orange-200 text-right' : 'text-[#495057]'
                      }`}
                    >
                      {msg.created_at
                        ? new Date(msg.created_at).toLocaleTimeString('pt-BR', {
                            hour: '2-digit',
                            minute: '2-digit',
                          })
                        : 'Agora'}
                    </span>
                  </div>

                  {isUser && (
                    <div className="w-8 h-8 rounded-xl bg-[#2D6A4F] text-white flex items-center justify-center shrink-0 mt-0.5 shadow-2xs">
                      <UserIcon className="w-4 h-4" />
                    </div>
                  )}
                </div>
              );
            })
          )}

          {isStreamingFirstToken && (
            <div className="flex gap-3 items-start text-xs text-[#495057]">
              <div className="w-8 h-8 rounded-xl bg-[#2D6A4F] text-white flex items-center justify-center shrink-0 mt-0.5">
                <ChefHat className="w-4 h-4" />
              </div>
              <div className="bg-[#FDFBF7] border border-[#E5DDD0] px-3.5 py-2.5 rounded-2xl rounded-tl-xs flex flex-wrap items-center gap-2.5 shadow-2xs max-w-[85%]">
                <span className="w-2 h-2 bg-[#E85D04] rounded-full animate-pulse shrink-0" />
                <span>{waitingStatusText}</span>
                {waitingSeconds >= 5 && (
                  <span className="text-[11px] font-mono text-slate-400 tabular-nums">
                    {waitingSeconds}s
                  </span>
                )}
                {waitingSeconds >= 10 && (
                  <button
                    type="button"
                    onClick={cancelMessage}
                    className="ml-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 underline cursor-pointer"
                  >
                    Cancelar
                  </button>
                )}
              </div>
            </div>
          )}

          <div ref={messagesEndRef} />
        </div>

        {/* Input Bar */}
        <div className="p-3 border-t border-[#E5DDD0] bg-[#FDFBF7] shrink-0">
          <form onSubmit={handleSend} className="flex gap-2 items-center">
            <input
              type="text"
              placeholder="Digite sua dúvida ou descreva ingredientes e receitas..."
              value={inputMessage}
              onChange={(e) => setInputMessage(e.target.value)}
              disabled={isSendingMessage}
              className="flex-1 min-h-[46px] rounded-xl border border-[#E5DDD0] bg-white px-4 py-2.5 text-sm text-[#212529] placeholder:text-[#495057] focus:border-[#E85D04] focus:outline-none focus:ring-2 focus:ring-[#E85D04]/15 transition-all shadow-2xs"
            />

            <Button
              type="submit"
              variant="primary"
              size="md"
              disabled={!inputMessage.trim() || isSendingMessage}
              className="min-h-[46px] px-4 rounded-xl shrink-0"
              aria-label="Enviar mensagem"
            >
              <Send className="w-4 h-4" />
            </Button>
          </form>
        </div>
      </div>

      <AiCredentialsModal
        isOpen={isCredentialsOpen}
        onClose={() => setIsCredentialsOpen(false)}
      />
    </div>
  );
};
