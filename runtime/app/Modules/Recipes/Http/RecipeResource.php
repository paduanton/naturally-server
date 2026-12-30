<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\RecipeData;

final class RecipeResource
{
    public static function detail(RecipeData $recipe): array
    {
        return self::data($recipe) + [
            'ingredients' => array_map(IngredientResource::data(...), $recipe->ingredients),
            'instructions' => array_map(InstructionResource::data(...), $recipe->instructions),
            'tags' => $recipe->tags,
        ];
    }

    public static function data(RecipeData $recipe): array
    {
        return [
            'id' => $recipe->id,
            'author' => ['id' => $recipe->author->id, 'name' => $recipe->author->name, 'username' => $recipe->author->username],
            'title' => $recipe->title, 'description' => $recipe->description,
            'cooking_time_seconds' => $recipe->cookingTimeSeconds,
            'category' => $recipe->category, 'meal_type' => $recipe->mealType, 'yields' => $recipe->yields,
            'cost' => $recipe->cost, 'complexity' => $recipe->complexity,
            'youtube_video_url' => $recipe->youtubeVideoUrl, 'notes' => $recipe->notes,
            'created_at' => $recipe->createdAt, 'updated_at' => $recipe->updatedAt,
        ];
    }
}
