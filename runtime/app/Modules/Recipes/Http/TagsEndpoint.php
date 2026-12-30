<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\ManageTags;
use App\Modules\Recipes\Application\RecipeNotFound;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class TagsEndpoint
{
    public function __construct(private ManageTags $tags) {}

    public function index(Request $request, string $recipe): JsonResponse
    {
        EmptyRecipeRead::validate($request);
        try {
            $tags = $this->tags->read(RecipeRouteId::parse($recipe));
        } catch (RecipeNotFound) {
            abort(404);
        }

        return new JsonResponse(['data' => $tags]);
    }

    public function replace(ReplaceTagsRequest $request, string $recipe): JsonResponse
    {
        try {
            $tags = $this->tags->replace(
                new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId()),
                RecipeRouteId::parse($recipe), $request->validated('body.tags'),
            );
        } catch (InactiveSession) {
            throw new AuthenticationException();
        } catch (RecipeNotFound) {
            abort(404);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['tags' => ['Invalid tags.']]);
        }

        return new JsonResponse(['data' => $tags]);
    }
}
