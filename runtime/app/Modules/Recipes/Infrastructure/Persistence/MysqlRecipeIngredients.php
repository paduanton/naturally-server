<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\RecipeIngredients;
use App\Modules\Recipes\Application\RecipeNotFound;
use App\Modules\Recipes\Domain\IngredientList;
use Illuminate\Support\Facades\DB;

final readonly class MysqlRecipeIngredients implements RecipeIngredients
{
    public function __construct(private OwnedRecipeLock $owners) {}

    public function read(int $id): array
    {
        if (!RecipeVisibility::query()->whereKey($id)->exists()) { throw new RecipeNotFound(); }

        return $this->items($id);
    }

    public function replace(SessionActor $actor, int $id, IngredientList $ingredients): array
    {
        return DB::transaction(function () use ($actor, $id, $ingredients): array {
            $this->owners->acquire($actor, $id);
            $rows = [];
            foreach ($ingredients->items as $index => $item) {
                $rows[] = ['recipe_id' => $id, 'position' => $index + 1] + $item;
            }
            if ($rows !== []) {
                Ingredient::query()->upsert($rows, ['recipe_id', 'position'], ['measure', 'description']);
            }
            Ingredient::query()->where('recipe_id', $id)->where('position', '>', count($rows))->delete();

            return $this->items($id);
        });
    }

    private function items(int $id): array
    {
        return Ingredient::query()->where('recipe_id', $id)->orderBy('position')->get()
            ->map(RecipeProjection::ingredient(...))
            ->all();
    }
}
