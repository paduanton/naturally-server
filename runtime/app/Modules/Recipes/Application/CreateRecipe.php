<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;

final readonly class CreateRecipe
{
    public function __construct(private RecipeCreation $creation) {}

    public function handle(SessionActor $actor, RecipeInput $input): RecipeData
    {
        return $this->creation->create($actor, $input->content());
    }
}
