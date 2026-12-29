<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;

interface RecipeRemoval
{
    public function remove(SessionActor $actor, int $id): void;
}
