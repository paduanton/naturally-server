<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\RecipeContent;

interface RecipeCreation
{
    public function create(SessionActor $actor, RecipeContent $content): RecipeData;
}
