<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\RecipeInstructions;
use App\Modules\Recipes\Application\RecipeNotFound;
use App\Modules\Recipes\Domain\InstructionList;
use Illuminate\Support\Facades\DB;

final readonly class MysqlRecipeInstructions implements RecipeInstructions
{
    public function __construct(private OwnedRecipeLock $owners) {}

    public function read(int $id): array
    {
        if (!RecipeVisibility::query()->whereKey($id)->exists()) { throw new RecipeNotFound(); }

        return $this->items($id);
    }

    public function replace(SessionActor $actor, int $id, InstructionList $instructions): array
    {
        return DB::transaction(function () use ($actor, $id, $instructions): array {
            $this->owners->acquire($actor, $id);
            $rows = [];
            foreach ($instructions->items as $index => $description) {
                $rows[] = ['recipe_id' => $id, 'position' => $index + 1, 'description' => $description];
            }
            if ($rows !== []) {
                Instruction::query()->upsert($rows, ['recipe_id', 'position'], ['description']);
            }
            Instruction::query()->where('recipe_id', $id)->where('position', '>', count($rows))->delete();

            return $this->items($id);
        });
    }

    private function items(int $id): array
    {
        return Instruction::query()->where('recipe_id', $id)->orderBy('position')->get()
            ->map(RecipeProjection::instruction(...))
            ->all();
    }
}
