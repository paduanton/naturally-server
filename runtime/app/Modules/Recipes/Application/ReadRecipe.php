<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

final readonly class ReadRecipe
{
    public function __construct(private PublicRecipeReader $recipes) {}

    public function handle(int $id): ?RecipeData
    {
        return $id < 1 ? null : $this->recipes->find($id);
    }
}
