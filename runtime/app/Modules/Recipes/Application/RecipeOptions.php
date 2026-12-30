<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Recipes\Domain\MealType;
use App\Modules\Recipes\Domain\RecipeCategory;

final class RecipeOptions
{
    public static function categories(): array
    {
        return array_map(static fn (RecipeCategory $category): string => $category->value, RecipeCategory::cases());
    }

    public static function mealTypes(): array
    {
        return array_map(static fn (MealType $meal): string => $meal->value, MealType::cases());
    }
}
