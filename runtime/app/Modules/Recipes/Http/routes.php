<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use Illuminate\Support\Facades\Route;

Route::get('api/v1/recipes/categories', [RecipeReferenceData::class, 'categories'])
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.categories');
Route::get('api/v1/recipes/meal-types', [RecipeReferenceData::class, 'mealTypes'])
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.meal-types');

Route::get('api/v1/recipes', RecipeDirectory::class)
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.index');

Route::get('api/v1/recipes/{recipe}', ReadRecipeEndpoint::class)->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.show');

Route::post('api/v1/recipes', StoreRecipe::class)
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.store');
