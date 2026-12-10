export type UnitType = 'g' | 'ml' | 'un';

export interface User {
  id: string;
  name: string;
  email: string;
  pending_email?: string | null;
}

export interface Ingredient {
  id: string;
  name: string;
  unit: UnitType;
  package_quantity: number;
  package_cost_brl: number;
  cost_per_unit_brl: number;
  notes?: string | null;
  created_at?: string;
  updated_at?: string;
}

export interface RecipeItem {
  id?: string;
  ingredient_id: string;
  name?: string;
  unit?: UnitType;
  quantity: number;
  display_quantity?: number | null;
  display_unit?: string | null;
  base_display?: string;
  household_display?: string | null;
  dual_display?: string;
  cost_per_unit_brl?: number;
  subtotal_cost_brl?: number;
}

export interface FinancialBreakdown {
  recipe_id: string;
  yield_quantity: number;
  yield_unit: string;
  prep_time_minutes: number;
  ingredients_cost_brl: number;
  labor_cost_brl: number;
  base_cost_brl: number;
  overhead_pct: number;
  overhead_value_brl: number;
  total_cost_brl: number;
  profit_margin_pct: number;
  profit_value_brl: number;
  suggested_selling_price_brl: number;
  cost_per_portion_brl: number;
  price_per_portion_brl: number;
  scenarios: {
    direct_sale: number;
    delivery_app_15pct: number;
    wholesale: number;
  };
  breakdown_items: Array<{
    id?: string;
    ingredient_id: string;
    name: string;
    unit: UnitType;
    quantity: number;
    display_quantity?: number | null;
    display_unit?: string | null;
    base_display?: string;
    household_display?: string | null;
    dual_display?: string;
    cost_per_unit_brl: number;
    subtotal_brl: number;
  }>;
}

export interface Recipe {
  id: string;
  name: string;
  description?: string | null;
  yield_quantity: number;
  yield_unit: string;
  prep_time_minutes: number;
  notes?: string | null;
  financials?: FinancialBreakdown;
  items?: RecipeItem[];
  created_at?: string;
  updated_at?: string;
}

export interface CostSetting {
  id?: string;
  overhead_pct: number;
  profit_margin_pct: number;
  labor_cost_per_hour_brl: number;
}

export interface AiMessage {
  id?: string;
  session_id?: string;
  role: 'user' | 'assistant';
  content: string;
  is_flagged?: boolean;
  actions_executed?: Array<{
    type: string;
    id?: string;
    name?: string;
    [key: string]: any;
  }>;
  created_at?: string;
}

export interface AiUserProfile {
  id?: string;
  preferences?: Record<string, any>;
  summary?: string;
  last_updated_at?: string;
}

export interface CatalogIngredient {
  name: string;
  original_name?: string;
  quantity: number;
  unit: UnitType;
  display_quantity?: number | null;
  display_unit?: string | null;
  base_display: string;
  household_display?: string | null;
  dual_display: string;
  suggested_package_quantity?: number | null;
  suggested_package_cost_brl?: number | null;
  in_pantry?: boolean;
  matched_ingredient_id?: string | null;
  matched_ingredient_name?: string | null;
  estimated_subtotal_brl?: number | null;
}

export interface CatalogRecipeOriginal {
  title: string;
  description?: string | null;
  instructions: string;
  vibe_tags: string[];
  ingredients: CatalogIngredient[];
}

export interface CatalogRecipe {
  id: string;
  slug: string;
  source: string;
  source_url?: string | null;
  license: string;
  language: string;
  display_language: string;
  is_translated: boolean;
  available_translations: string[];
  has_requested_translation?: boolean;
  title: string;
  description?: string | null;
  category: string;
  yield_quantity: number;
  yield_unit: string;
  prep_time_minutes: number;
  difficulty: 'facil' | 'medio' | 'avancado' | string;
  estimated_cost_tier: 'baixo' | 'medio' | 'alto' | string;
  vibe_tags: string[];
  ingredients: CatalogIngredient[];
  instructions: string;
  original?: CatalogRecipeOriginal | null;
  synced_at?: string | null;
}

export interface CatalogPantryPreview {
  matched_count: number;
  total_ingredients: number;
  missing_ingredients: string[];
  estimated_ingredients_cost_brl: number;
  ingredients: CatalogIngredient[];
}

export interface CatalogFacets {
  categories: string[];
  vibe_tags: string[];
  languages: string[];
  sources: string[];
}

export type AiProtocol = 'openai_compatible' | 'anthropic' | 'gemini';

export interface AiProtocolOption {
  id: AiProtocol;
  label: string;
  requires_base_url: boolean;
}

export interface AiPresetOption {
  id: string;
  name: string;
  description: string;
  protocol: AiProtocol;
  base_url: string | null;
  default_model: string;
  docs_url: string | null;
}

export interface AiCredentialSettings {
  is_active: boolean;
  preset: string;
  protocol: AiProtocol;
  base_url: string | null;
  model: string;
  has_api_key: boolean;
  key_hint: string | null;
  last_verified_at: string | null;
}

export interface AiRuntimeInfo {
  source: 'user' | 'system';
  provider: string;
  preset: string;
  protocol: AiProtocol;
  model: string;
}

export interface AiSecurityInfo {
  cipher: string;
  key_returned_to_client: boolean;
  https_only: boolean;
  ssrf_protection: boolean;
  isolated_per_user: boolean;
}

export interface AiCredentialsPayload {
  is_active: boolean;
  preset: string;
  protocol: AiProtocol;
  base_url: string | null;
  model: string;
  api_key?: string;
}

export interface AiModelOption {
  id: string;
  label: string;
}

export interface AiCredentialsResponse {
  message?: string;
  credential: AiCredentialSettings;
  presets: AiPresetOption[];
  protocols: AiProtocolOption[];
  system_default: {
    provider: string;
    model: string;
  };
  ai_runtime: AiRuntimeInfo;
  security: AiSecurityInfo;
}
