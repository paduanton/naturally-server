<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;

interface RecipeMetadataMutation
{
    public function patch(SessionActor $actor, int $id, RecipePatch $patch): RecipeData;
}
