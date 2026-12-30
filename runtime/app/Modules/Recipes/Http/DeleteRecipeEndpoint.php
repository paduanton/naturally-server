<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\DeleteRecipe;
use App\Modules\Recipes\Application\RecipeNotFound;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class DeleteRecipeEndpoint
{
    public function __construct(private DeleteRecipe $recipes) {}

    public function __invoke(Request $request, string $recipe): Response
    {
        $id = RecipeRouteId::parse($recipe);
        EmptyRecipeWrite::validate($request);
        try {
            $this->recipes->handle(new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId()), $id);
        } catch (InactiveSession) {
            throw new AuthenticationException();
        } catch (RecipeNotFound) {
            abort(404);
        }

        return new Response('', 204);
    }
}
