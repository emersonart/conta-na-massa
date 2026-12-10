<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogRecipeResource;
use App\Http\Resources\RecipeResource;
use App\Models\CatalogRecipe;
use App\Services\RecipeCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogRecipeController extends Controller
{
    public function __construct(
        protected RecipeCatalogService $catalogService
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

        $pantryPreview = $this->catalogService->previewWithUserPantry($request->user(), $catalogRecipe);

        return response()->json([
            'data' => (new CatalogRecipeResource($catalogRecipe))->resolve($request),
            'pantry_preview' => $pantryPreview,
        ]);
    }

    /**
     * Import a catalog recipe into the authenticated user's recipes & pantry.
     */
    public function import(Request $request, CatalogRecipe $catalogRecipe): JsonResponse
    {
        abort_if(!$catalogRecipe->is_active, 404);

        $result = $this->catalogService->importToUser($request->user(), $catalogRecipe);

        return response()->json([
            'data' => (new RecipeResource($result['recipe']))->resolve($request),
            'meta' => [
                'created_ingredients_count' => $result['created_ingredients_count'],
                'reused_ingredients_count' => $result['reused_ingredients_count'],
            ],
        ], 201);
    }
}
