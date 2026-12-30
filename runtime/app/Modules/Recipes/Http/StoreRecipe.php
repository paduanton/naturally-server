<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\CreateRecipe;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final readonly class StoreRecipe
{
    public function __construct(private CreateRecipe $creation) {}

    public function __invoke(CreateRecipeRequest $request): JsonResponse
    {
        try {
            $recipe = $this->creation->handle(
                new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId()),
                $request->inputData(),
            );
        } catch (InactiveSession) {
            throw new AuthenticationException();
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['recipe' => ['Invalid recipe metadata.']]);
        }

        return new JsonResponse(['data' => RecipeResource::data($recipe)], 201, ['Location' => '/api/v1/recipes/'.$recipe->id]);
    }
}
