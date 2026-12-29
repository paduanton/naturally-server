<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\InstructionList;

final readonly class ManageInstructions
{
    public function __construct(private RecipeInstructions $instructions) {}

    public function read(int $id): array
    {
        return $this->instructions->read($id);
    }

    public function replace(SessionActor $actor, int $id, array $instructions): array
    {
        return $this->instructions->replace($actor, $id, new InstructionList($instructions));
    }
}
