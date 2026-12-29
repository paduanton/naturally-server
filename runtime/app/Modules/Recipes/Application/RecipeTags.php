<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\TagList;

interface RecipeTags
{
    /** @return list<string> */
    public function read(int $id): array;

    /** @return list<string> */
    public function replace(SessionActor $actor, int $id, TagList $tags): array;
}
