<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\ReadRecipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ReadRecipeEndpoint
{
    public function __construct(private ReadRecipe $recipes) {}

    public function __invoke(Request $request, string $recipe): JsonResponse
    {
        $id = RecipeRouteId::parse($recipe);
        EmptyRecipeRead::validate($request);
        $data = $this->recipes->handle($id);
        abort_if($data === null, 404);

        return new JsonResponse(['data' => RecipeResource::detail($data)]);
    }
}
