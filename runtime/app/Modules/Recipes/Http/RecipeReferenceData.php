<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\RecipeOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RecipeReferenceData
{
    public function categories(Request $request): JsonResponse
    {
        EmptyRecipeRead::validate($request);

        return new JsonResponse(['data' => RecipeOptions::categories()]);
    }

    public function mealTypes(Request $request): JsonResponse
    {
        EmptyRecipeRead::validate($request);

        return new JsonResponse(['data' => RecipeOptions::mealTypes()]);
    }
}
