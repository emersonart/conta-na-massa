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
  error: string | null;
  fetchCatalog: (filters?: CatalogFilters) => Promise<void>;
  fetchCatalogDetail: (id: string) => Promise<void>;
  clearSelectedRecipe: () => void;
  importCatalogRecipe: (id: string) => Promise<{
    recipe: Recipe;
    created_ingredients_count: number;
    reused_ingredients_count: number;
  } | null>;
}

export const useCatalogStore = create<CatalogState>((set) => ({
  recipes: [],
  facets: { categories: [], vibe_tags: [] },
  selectedRecipe: null,
  pantryPreview: null,
  currentPage: 1,
  lastPage: 1,
  total: 0,
  isLoading: false,
  isDetailLoading: false,
  isImporting: false,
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

      const response = await apiClient.get('/catalog/recipes', { params });
      set({
        recipes: response.data.data || [],
        facets: response.data.meta?.facets || { categories: [], vibe_tags: [] },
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
    set({ isDetailLoading: true, error: null });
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

  clearSelectedRecipe: () => set({ selectedRecipe: null, pantryPreview: null }),

  importCatalogRecipe: async (id: string) => {
    set({ isImporting: true, error: null });
    try {
      const response = await apiClient.post(`/catalog/recipes/${id}/import`);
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
