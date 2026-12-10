import { create } from 'zustand';
import { apiClient } from '../api/client';
import type { CatalogFacets, CatalogPantryPreview, CatalogRecipe, Recipe } from '../types';
import { useIngredientStore } from './ingredientStore';
import { useRecipeStore } from './recipeStore';

export interface CatalogFilters {
  q?: string;
  category?: string;
  tags?: string[];
  ingredient?: string;
  max_prep_minutes?: number | null;
  language?: string;
  source?: string;
  page?: number;
}

interface CatalogState {
  recipes: CatalogRecipe[];
  facets: CatalogFacets;
  selectedRecipe: CatalogRecipe | null;
  pantryPreview: CatalogPantryPreview | null;
  currentPage: number;
  lastPage: number;
  total: number;
  isLoading: boolean;
  isDetailLoading: boolean;
  isImporting: boolean;
  isTranslating: boolean;
  translationError: string | null;
  error: string | null;
  fetchCatalog: (filters?: CatalogFilters) => Promise<void>;
  fetchCatalogDetail: (id: string) => Promise<void>;
  clearSelectedRecipe: () => void;
  translateCatalogRecipe: (id: string, targetLocale?: string, force?: boolean) => Promise<boolean>;
  importCatalogRecipe: (
    id: string,
    options?: { locale?: string; original?: boolean }
  ) => Promise<{
    recipe: Recipe;
    created_ingredients_count: number;
    reused_ingredients_count: number;
  } | null>;
}

export const useCatalogStore = create<CatalogState>((set, get) => ({
  recipes: [],
  facets: { categories: [], vibe_tags: [], languages: [], sources: [] },
  selectedRecipe: null,
  pantryPreview: null,
  currentPage: 1,
  lastPage: 1,
  total: 0,
  isLoading: false,
  isDetailLoading: false,
  isImporting: false,
  isTranslating: false,
  translationError: null,
  error: null,

  fetchCatalog: async (filters = {}) => {
    set({ isLoading: true, error: null });
    try {
      const params: Record<string, any> = {
        per_page: 12,
        page: filters.page || 1,
      };
      if (filters.q?.trim()) params.q = filters.q.trim();
      if (filters.category) params.category = filters.category;
      if (filters.tags && filters.tags.length > 0) params.tags = filters.tags.join(',');
      if (filters.ingredient?.trim()) params.ingredient = filters.ingredient.trim();
      if (filters.max_prep_minutes) params.max_prep_minutes = filters.max_prep_minutes;
      if (filters.language) params.language = filters.language;
      if (filters.source) params.source = filters.source;

      const response = await apiClient.get('/catalog/recipes', { params });
      set({
        recipes: response.data.data || [],
        facets: response.data.meta?.facets || { categories: [], vibe_tags: [], languages: [], sources: [] },
        currentPage: response.data.meta?.current_page || 1,
        lastPage: response.data.meta?.last_page || 1,
        total: response.data.meta?.total || 0,
        isLoading: false,
      });
    } catch (err: any) {
      set({
        error: err.response?.data?.message || 'Erro ao carregar catálogo de receitas.',
        isLoading: false,
      });
    }
  },

  fetchCatalogDetail: async (id: string) => {
    set({ isDetailLoading: true, error: null, translationError: null });
    try {
      const response = await apiClient.get(`/catalog/recipes/${id}`);
      set({
        selectedRecipe: response.data.data,
        pantryPreview: response.data.pantry_preview || null,
        isDetailLoading: false,
      });
    } catch (err: any) {
      set({
        error: err.response?.data?.message || 'Erro ao carregar detalhes da receita.',
        isDetailLoading: false,
      });
    }
  },

  clearSelectedRecipe: () => set({ selectedRecipe: null, pantryPreview: null, translationError: null }),

  translateCatalogRecipe: async (id: string, targetLocale = 'pt-BR', force = false) => {
    set({ isTranslating: true, translationError: null });
    try {
      const response = await apiClient.post(`/catalog/recipes/${id}/translate`, {
        target_locale: targetLocale,
        force,
      });
      const updated = response.data.data as CatalogRecipe;
      const preview = (response.data.pantry_preview as CatalogPantryPreview) || null;

      set({
        selectedRecipe: updated,
        pantryPreview: preview,
        recipes: get().recipes.map((r) => (r.id === id ? updated : r)),
        isTranslating: false,
      });
      return true;
    } catch (err: any) {
      set({
        translationError:
          err.response?.data?.message ||
          'Não foi possível traduzir a receita no momento.',
        isTranslating: false,
      });
      return false;
    }
  },

  importCatalogRecipe: async (id: string, options = {}) => {
    set({ isImporting: true, error: null });
    try {
      const response = await apiClient.post(`/catalog/recipes/${id}/import`, {
        locale: options.locale || 'pt-BR',
        original: Boolean(options.original),
      });
      const recipe = response.data.data as Recipe;
      const meta = response.data.meta || {};

      // Keep local stores synchronized
      useRecipeStore.getState().fetchRecipes();
      useIngredientStore.getState().fetchIngredients();

      set({ isImporting: false });
      return {
        recipe,
        created_ingredients_count: meta.created_ingredients_count ?? 0,
        reused_ingredients_count: meta.reused_ingredients_count ?? 0,
      };
    } catch (err: any) {
      set({
        error: err.response?.data?.message || 'Erro ao importar receita para fichas técnicas.',
        isImporting: false,
      });
      return null;
    }
  },
}));
