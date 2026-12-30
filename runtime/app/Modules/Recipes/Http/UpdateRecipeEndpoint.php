<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\RecipeNotFound;
use App\Modules\Recipes\Application\UpdateRecipe;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final readonly class UpdateRecipeEndpoint
{
    public function __construct(private UpdateRecipe $recipes) {}

    public function __invoke(UpdateRecipeRequest $request, string $recipe): JsonResponse
    {
        $id = RecipeRouteId::parse($recipe);
        try {
            $data = $this->recipes->handle(
                new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId()),
                $id, $request->inputData(),
            );
        } catch (InactiveSession) {
            throw new AuthenticationException();
        } catch (RecipeNotFound) {
            abort(404);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['recipe' => ['Invalid recipe change.']]);
        }

        return new JsonResponse(['data' => RecipeResource::data($data)]);
    }
}
