<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogRecipeResource;
use App\Http\Resources\RecipeResource;
use App\Models\CatalogRecipe;
use App\Services\CatalogTranslationService;
use App\Services\RecipeCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class CatalogRecipeController extends Controller
{
    public function __construct(
        protected RecipeCatalogService $catalogService,
        protected CatalogTranslationService $translationService
    ) {}

    /**
     * List and search catalog recipes with facets.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = [
            'q' => $request->input('q'),
            'category' => $request->input('category'),
            'tags' => $request->input('tags'),
            'ingredient' => $request->input('ingredient'),
            'max_prep_minutes' => $request->input('max_prep_minutes'),
            'difficulty' => $request->input('difficulty'),
            'cost_tier' => $request->input('cost_tier'),
            'language' => $request->input('language'),
            'source' => $request->input('source'),
            'translation_status' => $request->input('translation_status'),
            'locale' => $request->input('locale', 'pt-BR'),
        ];

        $perPage = min(50, max(1, (int) $request->input('per_page', 12)));
        $page = max(1, (int) $request->input('page', 1));

        $paginator = $this->catalogService->paginate($filters, $perPage, $page);
        $facets = $this->catalogService->listFacets();

        return CatalogRecipeResource::collection($paginator)
            ->additional([
                'meta' => [
                    'facets' => $facets,
                ],
            ])
            ->response();
    }

    /**
     * Show catalog recipe details along with user pantry preview.
     */
    public function show(Request $request, CatalogRecipe $catalogRecipe): JsonResponse
    {
        abort_if(!$catalogRecipe->is_active, 404);

        $locale = (string) $request->input('locale', 'pt-BR');
        $preferOriginal = $request->boolean('original', false);
        $pantryPreview = $this->catalogService->previewWithUserPantry(
            $request->user(),
            $catalogRecipe,
            $locale,
            $preferOriginal
        );

        return response()->json([
            'data' => (new CatalogRecipeResource($catalogRecipe))->resolve($request),
            'pantry_preview' => $pantryPreview,
        ]);
    }

    /**
     * Translate a catalog recipe on demand while preserving original fields.
     */
    public function translate(Request $request, CatalogRecipe $catalogRecipe): JsonResponse
    {
        abort_if(!$catalogRecipe->is_active, 404);

        $validated = $request->validate([
            'target_locale' => ['nullable', 'string', 'max:10'],
            'force' => ['nullable', 'boolean'],
        ]);

        $targetLocale = (string) ($validated['target_locale'] ?? 'pt-BR');
        $force = (bool) ($validated['force'] ?? false);

        try {
            $result = $this->translationService->translate($catalogRecipe, $targetLocale, $force, $request->user());
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 503);
        }

        $updated = $result['recipe'];
        $request->merge(['locale' => $result['locale'], 'original' => false]);
        $pantryPreview = $this->catalogService->previewWithUserPantry(
            $request->user(),
            $updated,
            $result['locale'],
            false
        );

        return response()->json([
            'data' => (new CatalogRecipeResource($updated))->resolve($request),
            'pantry_preview' => $pantryPreview,
            'meta' => [
                'status' => $result['status'],
                'locale' => $result['locale'],
                'translator' => $result['translator'] ?? null,
            ],
        ]);
    }

    /**
     * Import a catalog recipe into the authenticated user's recipes & pantry.
     */
    public function import(Request $request, CatalogRecipe $catalogRecipe): JsonResponse
    {
        abort_if(!$catalogRecipe->is_active, 404);

        $locale = (string) $request->input('locale', 'pt-BR');
        $preferOriginal = $request->boolean('original', false);

        $result = $this->catalogService->importToUser(
            $request->user(),
            $catalogRecipe,
            $locale,
            $preferOriginal
        );

        return response()->json([
            'data' => (new RecipeResource($result['recipe']))->resolve($request),
            'meta' => [
                'created_ingredients_count' => $result['created_ingredients_count'],
                'reused_ingredients_count' => $result['reused_ingredients_count'],
            ],
        ], 201);
    }
}
