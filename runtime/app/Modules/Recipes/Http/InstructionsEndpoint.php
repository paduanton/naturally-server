<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\ManageInstructions;
use App\Modules\Recipes\Application\RecipeNotFound;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class InstructionsEndpoint
{
    public function __construct(private ManageInstructions $instructions) {}

    public function index(Request $request, string $recipe): JsonResponse
    {
        EmptyRecipeRead::validate($request);
        try {
            $items = $this->instructions->read(RecipeRouteId::parse($recipe));
        } catch (RecipeNotFound) {
            abort(404);
        }

        return new JsonResponse(['data' => array_map(InstructionResource::data(...), $items)]);
    }

    public function replace(ReplaceInstructionsRequest $request, string $recipe): JsonResponse
    {
        try {
            $items = $this->instructions->replace(
                new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId()),
                RecipeRouteId::parse($recipe), $request->validated('body.instructions'),
            );
        } catch (InactiveSession) {
            throw new AuthenticationException();
        } catch (RecipeNotFound) {
            abort(404);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['instructions' => ['Invalid instructions.']]);
        }

        return new JsonResponse(['data' => array_map(InstructionResource::data(...), $items)]);
    }
}
