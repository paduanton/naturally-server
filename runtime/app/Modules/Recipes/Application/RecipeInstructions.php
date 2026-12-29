<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\InstructionList;

interface RecipeInstructions
{
    /** @return list<InstructionData> */
    public function read(int $id): array;

    /** @return list<InstructionData> */
    public function replace(SessionActor $actor, int $id, InstructionList $instructions): array;
}
