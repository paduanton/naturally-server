<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SessionAuthorization;
use App\Modules\Recipes\Application\RecipeNotFound;
use App\Modules\Recipes\Application\RecipeRemoval;
use Illuminate\Support\Facades\DB;

final readonly class MysqlRecipeRemoval implements RecipeRemoval
{
    public function __construct(private SessionAuthorization $sessions) {}

    public function remove(SessionActor $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->sessions->lock($actor);
            $recipe = Recipe::withTrashed()->lockForUpdate()->find($id);
            if ($recipe === null) { return; }
            if ($recipe->user_id !== $actor->actorId) { throw new RecipeNotFound(); }
            if (!$recipe->trashed()) { $recipe->delete(); }
        });
    }
}
