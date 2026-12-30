<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;

final readonly class DeleteRecipe
{
    public function __construct(private RecipeRemoval $recipes) {}

    public function handle(SessionActor $actor, int $id): void
    {
        if ($id < 1) { throw new RecipeNotFound(); }
        $this->recipes->remove($actor, $id);
    }
}
