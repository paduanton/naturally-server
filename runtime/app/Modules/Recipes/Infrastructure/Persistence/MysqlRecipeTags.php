<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\RecipeNotFound;
use App\Modules\Recipes\Application\RecipeTags;
use App\Modules\Recipes\Domain\TagList;
use Illuminate\Support\Facades\DB;

final readonly class MysqlRecipeTags implements RecipeTags
{
    public function __construct(private OwnedRecipeLock $owners) {}

    public function read(int $id): array
    {
        $recipe = RecipeVisibility::query()->find($id);
        if ($recipe === null) { throw new RecipeNotFound(); }

        return $this->labels($recipe);
    }

    public function replace(SessionActor $actor, int $id, TagList $tags): array
    {
        return DB::transaction(function () use ($actor, $id, $tags): array {
            $recipe = $this->owners->acquire($actor, $id);
            $ids = [];
            if ($tags->items !== []) {
                $rows = array_map(static fn (string $label): array => ['hashtag' => $label], $tags->items);
                Tag::query()->upsert($rows, ['hashtag'], ['updated_at']);
                $ids = Tag::query()->whereIn('hashtag', $tags->items)->pluck('id')->all();
            }
            $recipe->tags()->sync($ids);

            return $this->labels($recipe);
        }, attempts: 3);
    }

    private function labels(Recipe $recipe): array
    {
        return $recipe->tags()->orderBy('tags.hashtag')->orderBy('tags.id')->pluck('tags.hashtag')->all();
    }
}
