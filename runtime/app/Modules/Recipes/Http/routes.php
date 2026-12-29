<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use Illuminate\Support\Facades\Route;

Route::post('api/v1/recipes', StoreRecipe::class)
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:recipes-write'])->name('recipes.store');
