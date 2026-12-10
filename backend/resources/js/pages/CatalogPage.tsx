import React, { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useCatalogStore } from '../stores/catalogStore';
import { Button } from '../components/ui/Button';
import { Badge } from '../components/ui/Badge';
import { Modal } from '../components/ui/Modal';
import {
  Compass,
  Search,
  Clock,
  CheckCircle2,
  PlusCircle,
  Sparkles,
  BookOpen,
  ChefHat,
  ArrowRight,
  Layers,
} from 'lucide-react';

const DIFFICULTY_LABELS: Record<string, string> = {
  facil: 'Fácil',
  medio: 'Média',
  avancado: 'Avançada',
};

const COST_TIER_LABELS: Record<string, string> = {
  baixo: 'Baixo custo',
  medio: 'Custo médio',
  alto: 'Custo alto',
};

export const CatalogPage: React.FC = () => {
  const navigate = useNavigate();
  const {
    recipes,
    facets,
    selectedRecipe,
    pantryPreview,
    currentPage,
    lastPage,
    total,
    isLoading,
    isDetailLoading,
    isImporting,
    fetchCatalog,
    fetchCatalogDetail,
    clearSelectedRecipe,
    importCatalogRecipe,
  } = useCatalogStore();

  const [searchTerm, setSearchTerm] = useState('');
  const [selectedCategory, setSelectedCategory] = useState('');
  const [selectedTags, setSelectedTags] = useState<string[]>([]);
  const [maxPrepMinutes, setMaxPrepMinutes] = useState<number | null>(null);
  const [page, setPage] = useState(1);

  useEffect(() => {
    const timer = setTimeout(() => {
      fetchCatalog({
        q: searchTerm,
        category: selectedCategory,
        tags: selectedTags,
        max_prep_minutes: maxPrepMinutes,
        page,
      });
    }, 150);

    return () => clearTimeout(timer);
  }, [searchTerm, selectedCategory, selectedTags, maxPrepMinutes, page, fetchCatalog]);

  const toggleTag = (tag: string) => {
    setPage(1);
    setSelectedTags((prev) =>
      prev.includes(tag) ? prev.filter((t) => t !== tag) : [...prev, tag]
    );
  };

  const clearFilters = () => {
    setSearchTerm('');
    setSelectedCategory('');
    setSelectedTags([]);
    setMaxPrepMinutes(null);
    setPage(1);
  };

  const handleImport = async () => {
    if (!selectedRecipe) return;
    const res = await importCatalogRecipe(selectedRecipe.id);
    if (res?.recipe?.id) {
      clearSelectedRecipe();
      navigate(`/recipes/${res.recipe.id}`);
    }
  };

  const hasActiveFilters =
    Boolean(searchTerm) || Boolean(selectedCategory) || selectedTags.length > 0 || Boolean(maxPrepMinutes);

  return (
    <div className="space-y-6 animate-fadeIn">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl sm:text-2xl font-extrabold font-heading text-[#212529] tracking-tight flex items-center gap-2">
            <Compass className="w-6 h-6 text-[#E85D04]" /> Catálogo de Receitas
          </h2>
          <p className="text-xs sm:text-sm text-[#495057] mt-1">
            Explore receitas curadas com medidas exatas e caseiras, cruze com sua despensa e importe direto para a ficha técnica.
          </p>
        </div>

        <Button
          variant="outline"
          size="md"
          onClick={() => navigate('/vibe')}
          leftIcon={<ChefHat className="w-4 h-4 text-[#2D6A4F]" />}
          className="shrink-0 self-start sm:self-auto"
        >
          Pedir sugestões ao Chef Vibe
        </Button>
      </div>

      {/* Filters Surface */}
      <div className="bg-[#FDFBF7] p-4 rounded-2xl border border-[#E5DDD0] shadow-warm space-y-3">
        <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
          <div className="relative md:col-span-6">
            <Search className="w-4 h-4 text-[#495057] absolute left-3.5 top-3 pointer-events-none" />
            <input
              type="text"
              placeholder="Buscar por receita, ingrediente (ex: Ninho, morango) ou tag..."
              value={searchTerm}
              onChange={(e) => {
                setSearchTerm(e.target.value);
                setPage(1);
              }}
              className="w-full h-10 rounded-xl border border-[#E5DDD0] bg-white pl-9 pr-8 text-sm text-[#212529] placeholder:text-[#495057] focus:border-[#E85D04] focus:outline-none focus:ring-2 focus:ring-[#E85D04]/20 shadow-2xs"
            />
            {searchTerm && (
              <button
                type="button"
                onClick={() => {
                  setSearchTerm('');
                  setPage(1);
                }}
                className="absolute right-2.5 top-2.5 text-slate-400 hover:text-slate-600 p-0.5 cursor-pointer"
                title="Limpar busca"
              >
                ×
              </button>
            )}
          </div>

          <div className="md:col-span-3">
            <select
              value={selectedCategory}
              onChange={(e) => {
                setSelectedCategory(e.target.value);
                setPage(1);
              }}
              className="w-full h-10 rounded-xl border border-[#E5DDD0] bg-white px-3 text-sm text-[#212529] focus:border-[#E85D04] focus:outline-none cursor-pointer"
              aria-label="Filtrar por categoria"
            >
              <option value="">Todas as categorias</option>
              {facets.categories.map((cat) => (
                <option key={cat} value={cat}>
                  {cat}
                </option>
              ))}
            </select>
          </div>

          <div className="md:col-span-3">
            <select
              value={maxPrepMinutes ?? ''}
              onChange={(e) => {
                setMaxPrepMinutes(e.target.value ? Number(e.target.value) : null);
                setPage(1);
              }}
              className="w-full h-10 rounded-xl border border-[#E5DDD0] bg-white px-3 text-sm text-[#212529] focus:border-[#E85D04] focus:outline-none cursor-pointer"
              aria-label="Filtrar por tempo de preparo"
            >
              <option value="">Qualquer tempo de preparo</option>
              <option value="30">Rápidas (até 30 min)</option>
              <option value="45">Até 45 min</option>
              <option value="60">Até 60 min</option>
            </select>
          </div>
        </div>

        {/* Vibe Tag Chips */}
        {facets.vibe_tags.length > 0 && (
          <div className="flex flex-wrap items-center gap-1.5 pt-1">
            <span className="text-[11px] font-bold uppercase tracking-wider text-[#495057] mr-1 flex items-center gap-1 font-heading">
              <Sparkles className="w-3 h-3 text-[#E85D04]" /> Vibe:
            </span>
            {facets.vibe_tags.slice(0, 12).map((tag) => {
              const active = selectedTags.includes(tag);
              return (
                <button
                  key={tag}
                  type="button"
                  onClick={() => toggleTag(tag)}
                  className={`px-2.5 py-1 rounded-lg text-xs font-medium transition-all cursor-pointer border ${
                    active
                      ? 'bg-[#E85D04] text-white border-[#E85D04] shadow-2xs'
                      : 'bg-white text-[#495057] border-[#E5DDD0] hover:border-[#E85D04]/60 hover:text-[#212529]'
                  }`}
                >
                  {tag}
                </button>
              );
            })}
            {hasActiveFilters && (
              <button
                type="button"
                onClick={clearFilters}
                className="ml-auto text-xs font-semibold text-[#E85D04] hover:underline cursor-pointer"
              >
                Limpar filtros
              </button>
            )}
          </div>
        )}
      </div>

      {/* Results Count */}
      <div className="flex items-center justify-between text-xs text-[#495057] font-medium">
        <span>
          {total} {total === 1 ? 'receita disponível' : 'receitas disponíveis'}
        </span>
        {lastPage > 1 && (
          <span className="tabular-nums">
            Página {currentPage} de {lastPage}
          </span>
        )}
      </div>

      {/* Grid of Catalog Recipes */}
      {isLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {Array.from({ length: 6 }).map((_, idx) => (
            <div
              key={idx}
              className="h-52 rounded-2xl bg-[#FDFBF7] border border-[#E5DDD0] animate-pulse p-5"
            />
          ))}
        </div>
      ) : recipes.length === 0 ? (
        <div className="bg-[#FDFBF7] rounded-2xl border border-[#E5DDD0] text-center py-16 px-4 space-y-3 shadow-warm">
          <div className="w-14 h-14 rounded-2xl bg-[#FFF4ED] text-[#E85D04] flex items-center justify-center mx-auto">
            <BookOpen className="w-7 h-7" />
          </div>
          <div className="max-w-sm mx-auto">
            <h3 className="font-bold text-base text-[#212529] font-heading">
              Nenhuma receita encontrada no catálogo
            </h3>
            <p className="text-xs text-[#495057] mt-1">
              Tente remover algum filtro ou buscar por outro ingrediente.
            </p>
          </div>
          {hasActiveFilters && (
            <Button variant="outline" size="sm" onClick={clearFilters}>
              Limpar Filtros
            </Button>
          )}
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {recipes.map((recipe) => (
            <div
              key={recipe.id}
              onClick={() => fetchCatalogDetail(recipe.id)}
              className="bg-[#FDFBF7] rounded-2xl border border-[#E5DDD0] p-5 shadow-warm hover:border-[#E85D04]/60 hover:bg-white transition-all cursor-pointer flex flex-col justify-between space-y-4 group"
            >
              <div className="space-y-2.5">
                <div className="flex items-center justify-between gap-2">
                  <Badge variant="paprika" size="sm">
                    {recipe.category}
                  </Badge>
                  <span className="text-[11px] text-[#495057] flex items-center gap-1 tabular-nums">
                    <Clock className="w-3.5 h-3.5 text-[#495057]" />
                    {recipe.prep_time_minutes} min
                  </span>
                </div>

                <h3 className="font-bold text-base text-[#212529] group-hover:text-[#E85D04] transition-colors font-heading leading-snug">
                  {recipe.title}
                </h3>

                {recipe.description && (
                  <p className="text-xs text-[#495057] line-clamp-2 leading-relaxed">
                    {recipe.description}
                  </p>
                )}

                <div className="flex flex-wrap gap-1 pt-1">
                  {recipe.vibe_tags.slice(0, 3).map((tag) => (
                    <Badge key={tag} variant="neutral" size="sm">
                      {tag}
                    </Badge>
                  ))}
                </div>
              </div>

              <div className="pt-3 border-t border-[#E5DDD0]/70 flex items-center justify-between text-xs">
                <span className="font-medium text-[#343A40] tabular-nums flex items-center gap-1">
                  <Layers className="w-3.5 h-3.5 text-[#2D6A4F]" />
                  {recipe.yield_quantity} {recipe.yield_unit}
                </span>

                <span className="font-semibold text-[#E85D04] flex items-center gap-1 group-hover:translate-x-0.5 transition-transform">
                  Ver Receita <ArrowRight className="w-3.5 h-3.5" />
                </span>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Pagination */}
      {lastPage > 1 && (
        <div className="flex items-center justify-center gap-2 pt-2">
          <Button
            variant="outline"
            size="sm"
            disabled={currentPage <= 1}
            onClick={() => setPage((p) => Math.max(1, p - 1))}
          >
            Anterior
          </Button>
          <span className="text-xs font-semibold text-[#495057] px-3 tabular-nums">
            {currentPage} / {lastPage}
          </span>
          <Button
            variant="outline"
            size="sm"
            disabled={currentPage >= lastPage}
            onClick={() => setPage((p) => Math.min(lastPage, p + 1))}
          >
            Próxima
          </Button>
        </div>
      )}

      {/* Detail & Pantry Cross-Reference Modal */}
      <Modal
        isOpen={Boolean(selectedRecipe) || isDetailLoading}
        onClose={clearSelectedRecipe}
        title={selectedRecipe?.title || 'Carregando receita...'}
        subtitle={
          selectedRecipe
            ? `${selectedRecipe.category} • ${selectedRecipe.yield_quantity} ${selectedRecipe.yield_unit} • ${selectedRecipe.prep_time_minutes} min`
            : undefined
        }
        maxWidth="lg"
      >
        {isDetailLoading || !selectedRecipe ? (
          <div className="py-12 text-center text-sm text-[#495057]">
            Cruzando ingredientes com sua despensa...
          </div>
        ) : (
          <div className="space-y-5">
            {selectedRecipe.description && (
              <p className="text-sm text-[#495057] leading-relaxed">
                {selectedRecipe.description}
              </p>
            )}

            <div className="flex flex-wrap gap-1.5">
              <Badge variant="sage" size="sm">
                Dificuldade: {DIFFICULTY_LABELS[selectedRecipe.difficulty] || selectedRecipe.difficulty}
              </Badge>
              <Badge variant="mustard" size="sm">
                {COST_TIER_LABELS[selectedRecipe.estimated_cost_tier] || selectedRecipe.estimated_cost_tier}
              </Badge>
              {selectedRecipe.vibe_tags.map((tag) => (
                <Badge key={tag} variant="neutral" size="sm">
                  {tag}
                </Badge>
              ))}
            </div>

            {/* Pantry Coverage Banner */}
            {pantryPreview && (
              <div className="p-3.5 rounded-xl bg-[#D8F3DC]/40 border border-[#74C69D]/60 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div className="text-xs text-[#1B4332]">
                  <strong className="font-heading text-sm block">
                    Cobertura na sua despensa: {pantryPreview.matched_count} de {pantryPreview.total_ingredients} insumos
                  </strong>
                  <span>
                    {pantryPreview.missing_ingredients.length === 0
                      ? 'Todos os insumos já possuem preço na sua despensa!'
                      : `Ao importar, ${pantryPreview.missing_ingredients.length} insumo(s) novo(s) serão adicionados à despensa com preço sugerido para revisão.`}
                  </span>
                </div>
                {pantryPreview.estimated_ingredients_cost_brl > 0 && (
                  <div className="text-left sm:text-right shrink-0">
                    <span className="text-[11px] text-[#2D6A4F] block">Custo dos itens já cadastrados</span>
                    <span className="text-base font-extrabold text-[#1B4332] tabular-nums font-heading">
                      R$ {pantryPreview.estimated_ingredients_cost_brl.toFixed(2)}
                    </span>
                  </div>
                )}
              </div>
            )}

            {/* Ingredients List with Dual Display */}
            <div className="space-y-2">
              <h4 className="text-sm font-bold font-heading text-[#212529]">
                Ingredientes (Medida Exata + Medida Caseira)
              </h4>
              <div className="divide-y divide-[#E5DDD0]/60 rounded-xl border border-[#E5DDD0] bg-[#FDFBF7] overflow-hidden">
                {(pantryPreview?.ingredients || selectedRecipe.ingredients).map((ing, idx) => (
                  <div key={idx} className="px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs">
                    <div className="min-w-0">
                      <span className="font-semibold text-[#212529] block">{ing.name}</span>
                      <span className="text-[#495057] tabular-nums">{ing.dual_display}</span>
                    </div>
                    <div className="shrink-0">
                      {ing.in_pantry ? (
                        <Badge variant="sage" size="sm">
                          <CheckCircle2 className="w-3 h-3" /> Na despensa
                        </Badge>
                      ) : (
                        <Badge variant="neutral" size="sm">
                          <PlusCircle className="w-3 h-3" /> Novo insumo
                        </Badge>
                      )}
                    </div>
                  </div>
                ))}
              </div>
            </div>

            {/* Instructions */}
            <div className="space-y-1.5">
              <h4 className="text-sm font-bold font-heading text-[#212529]">
                Modo de Preparo
              </h4>
              <div className="p-3.5 rounded-xl bg-[#FDFBF7] border border-[#E5DDD0] text-xs sm:text-sm text-[#343A40] whitespace-pre-line leading-relaxed">
                {selectedRecipe.instructions}
              </div>
            </div>

            {selectedRecipe.source_url && (
              <p className="text-[11px] text-[#495057]">
                Fonte: {selectedRecipe.source_url} • Licença: {selectedRecipe.license}
              </p>
            )}

            <div className="flex justify-end gap-3 pt-2 border-t border-[#E5DDD0]/60">
              <Button variant="outline" type="button" onClick={clearSelectedRecipe}>
                Fechar
              </Button>
              <Button
                variant="primary"
                type="button"
                isLoading={isImporting}
                onClick={handleImport}
                leftIcon={<PlusCircle className="w-4 h-4" />}
              >
                Importar para Minhas Fichas
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
};
