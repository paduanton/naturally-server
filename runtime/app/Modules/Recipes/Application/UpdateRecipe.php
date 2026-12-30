<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;

final readonly class UpdateRecipe
{
    public function __construct(private RecipeMetadataMutation $recipes) {}

    public function handle(SessionActor $actor, int $id, RecipePatch $patch): RecipeData
    {
        if ($id < 1) { throw new RecipeNotFound(); }

        return $this->recipes->patch($actor, $id, $patch);
    }
}
