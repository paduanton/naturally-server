<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\ManageIngredients;
use App\Modules\Recipes\Application\RecipeNotFound;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class IngredientsEndpoint
{
    public function __construct(private ManageIngredients $ingredients) {}

    public function index(Request $request, string $recipe): JsonResponse
    {
        EmptyRecipeRead::validate($request);
        try {
            $items = $this->ingredients->read(RecipeRouteId::parse($recipe));
        } catch (RecipeNotFound) {
            abort(404);
        }

        return new JsonResponse(['data' => array_map(IngredientResource::data(...), $items)]);
    }

    public function replace(ReplaceIngredientsRequest $request, string $recipe): JsonResponse
    {
        try {
            $items = $this->ingredients->replace(
                new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId()),
                RecipeRouteId::parse($recipe), $request->validated('body.ingredients'),
            );
        } catch (InactiveSession) {
            throw new AuthenticationException();
        } catch (RecipeNotFound) {
            abort(404);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['ingredients' => ['Invalid ingredients.']]);
        }

        return new JsonResponse(['data' => array_map(IngredientResource::data(...), $items)]);
    }
}
