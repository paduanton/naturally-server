<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\IngredientList;

interface RecipeIngredients
{
    /** @return list<IngredientData> */
    public function read(int $id): array;

    /** @return list<IngredientData> */
    public function replace(SessionActor $actor, int $id, IngredientList $ingredients): array;
}
