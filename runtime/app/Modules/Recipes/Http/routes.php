<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use Illuminate\Support\Facades\Route;

Route::get('api/v1/recipes/{recipe}/tags', [TagsEndpoint::class, 'index'])->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.tags.index');
Route::put('api/v1/recipes/{recipe}/tags', [TagsEndpoint::class, 'replace'])->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.tags.replace');

Route::get('api/v1/recipes/{recipe}/instructions', [InstructionsEndpoint::class, 'index'])->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.instructions.index');
Route::put('api/v1/recipes/{recipe}/instructions', [InstructionsEndpoint::class, 'replace'])->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.instructions.replace');

Route::get('api/v1/recipes/{recipe}/ingredients', [IngredientsEndpoint::class, 'index'])->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.boundary', 'identity.throttle:recipes-read'])->name('recipes.ingredients.index');
Route::put('api/v1/recipes/{recipe}/ingredients', [IngredientsEndpoint::class, 'replace'])->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.ingredients.replace');

Route::delete('api/v1/recipes/{recipe}', DeleteRecipeEndpoint::class)->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.destroy');

Route::patch('api/v1/recipes/{recipe}', UpdateRecipeEndpoint::class)->where('recipe', '[1-9][0-9]*')
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.update');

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
