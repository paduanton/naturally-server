<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Recipes\Domain\RecipeSelection;

interface PublicRecipeReader
{
    public function find(int $id): ?RecipeData;
    public function page(RecipeSelection $selection): RecipePage;
}
