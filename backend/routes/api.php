<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AiChatController;
use App\Http\Controllers\Api\AiCredentialsController;
use App\Http\Controllers\Api\AiProfileController;
use App\Http\Controllers\Api\AiUsageController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogRecipeController;
use App\Http\Controllers\Api\CostSettingsController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\IngredientController;
use App\Http\Controllers\Api\MeasureController;
use App\Http\Controllers\Api\RecipeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Conta na Massa (v1)
|--------------------------------------------------------------------------
*/

// Health Check Endpoint (Public)
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
    ]);
});

// Public Authentication Endpoints (with rate limiting)
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/reset-password/validate', [AuthController::class, 'validateResetToken'])->middleware('throttle:15,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::post('/email-change/validate', [AccountController::class, 'validateEmailChangeToken'])->middleware('throttle:15,1');
    Route::post('/email-change/confirm', [AccountController::class, 'confirmEmailChange'])->middleware('throttle:10,1');
});

// Protected Endpoints (Requires Sanctum Bearer Token / Session)
Route::middleware(['auth:sanctum', 'sentry.user'])->group(function () {
    // Current User Profile & Logout
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::put('/auth/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:10,1');
    Route::put('/auth/password', [AccountController::class, 'updatePassword'])->middleware('throttle:5,1');

    // Dashboard Summary
    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

    // Ingredients CRUD
    Route::apiResource('ingredients', IngredientController::class);

    // Recipes CRUD
    Route::apiResource('recipes', RecipeController::class);

    // Culinary Measures & Dual Conversion
    Route::get('/measures/units', [MeasureController::class, 'units']);
    Route::post('/measures/convert', [MeasureController::class, 'convert']);

    // Shared Recipe Catalog & Import
    Route::get('/catalog/recipes', [CatalogRecipeController::class, 'index']);
    Route::get('/catalog/recipes/{catalogRecipe}', [CatalogRecipeController::class, 'show']);
    Route::post('/catalog/recipes/{catalogRecipe}/translate', [CatalogRecipeController::class, 'translate'])->middleware('throttle:15,1');
    Route::post('/catalog/recipes/{catalogRecipe}/import', [CatalogRecipeController::class, 'import']);

    // Cost Settings & Pricing Configuration
    Route::get('/cost-settings', [CostSettingsController::class, 'show']);
    Route::put('/cost-settings', [CostSettingsController::class, 'update']);

    // Modo Vibe — AI Chef Assistant (Rate limited per minute)
    Route::prefix('ai')->group(function () {
        Route::get('/usage/stats', [AiUsageController::class, 'stats']);
        Route::post('/chat', [AiChatController::class, 'chat'])->middleware('throttle:20,1');
        Route::get('/sessions', [AiChatController::class, 'sessions']);
        Route::get('/history', [AiChatController::class, 'history']);
        Route::get('/profile', [AiProfileController::class, 'show']);
        Route::delete('/history', [AiChatController::class, 'clearHistory']);
        Route::get('/credentials', [AiCredentialsController::class, 'show']);
        Route::put('/credentials', [AiCredentialsController::class, 'update'])->middleware('throttle:10,1');
        Route::post('/credentials/test', [AiCredentialsController::class, 'test'])->middleware('throttle:10,1');
        Route::post('/credentials/models', [AiCredentialsController::class, 'models'])->middleware('throttle:15,1');
        Route::delete('/credentials', [AiCredentialsController::class, 'destroy'])->middleware('throttle:10,1');
    });
});
