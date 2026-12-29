<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SessionAuthorization;
use App\Modules\Recipes\Application\RecipeNotFound;

final readonly class OwnedRecipeLock
{
    public function __construct(private SessionAuthorization $sessions) {}

    public function acquire(SessionActor $actor, int $id): Recipe
    {
        $this->sessions->lock($actor);
        $recipe = Recipe::query()->where('user_id', $actor->actorId)->lockForUpdate()->find($id);
        if ($recipe === null) { throw new RecipeNotFound(); }

        return $recipe;
    }
}
