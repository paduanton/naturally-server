<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Domain\TagList;

final readonly class ManageTags
{
    public function __construct(private RecipeTags $tags) {}

    public function read(int $id): array
    {
        return $this->tags->read($id);
    }

    public function replace(SessionActor $actor, int $id, array $tags): array
    {
        return $this->tags->replace($actor, $id, new TagList($tags));
    }
}
