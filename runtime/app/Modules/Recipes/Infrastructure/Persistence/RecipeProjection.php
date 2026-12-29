<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\PublicProfileData;
use App\Modules\Recipes\Application\RecipeData;

final class RecipeProjection
{
    public static function data(Recipe $recipe, PublicProfileData $author): RecipeData
    {
        return new RecipeData(
            id: $recipe->id, author: $author, title: $recipe->title, description: $recipe->description,
            cookingTimeSeconds: $recipe->cooking_time_seconds, category: $recipe->category->value,
            mealType: $recipe->meal_type->value, yields: $recipe->yields, cost: $recipe->cost,
            complexity: $recipe->complexity, youtubeVideoUrl: $recipe->youtube_video_url, notes: $recipe->notes,
            createdAt: $recipe->created_at->toIso8601String(), updatedAt: $recipe->updated_at->toIso8601String(),
        );
    }
}
