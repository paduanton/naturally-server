<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\IngredientList;

final readonly class ManageIngredients
{
    public function __construct(private RecipeIngredients $ingredients) {}

    public function read(int $id): array
    {
        return $this->ingredients->read($id);
    }

    public function replace(SessionActor $actor, int $id, array $ingredients): array
    {
        return $this->ingredients->replace($actor, $id, new IngredientList($ingredients));
    }
}
