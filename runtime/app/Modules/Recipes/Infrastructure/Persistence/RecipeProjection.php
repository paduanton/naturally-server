<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\PublicProfileData;
use App\Modules\Recipes\Application\IngredientData;
use App\Modules\Recipes\Application\InstructionData;
use App\Modules\Recipes\Application\RecipeData;
use App\Modules\Recipes\Domain\RecipeContent;

final class RecipeProjection
{
    public static function attributes(RecipeContent $content): array
    {
        return [
            'title' => $content->title, 'description' => $content->description,
            'cooking_time_seconds' => $content->cookingTimeSeconds, 'category' => $content->category,
            'meal_type' => $content->mealType, 'yields' => $content->yields, 'cost' => $content->cost,
            'complexity' => $content->complexity, 'youtube_video_url' => $content->youtubeVideoUrl, 'notes' => $content->notes,
        ];
    }

    public static function data(Recipe $recipe, PublicProfileData $author): RecipeData
    {
        return new RecipeData(
            id: $recipe->id, author: $author, title: $recipe->title, description: $recipe->description,
            cookingTimeSeconds: $recipe->cooking_time_seconds, category: $recipe->category->value,
            mealType: $recipe->meal_type->value, yields: $recipe->yields, cost: $recipe->cost,
            complexity: $recipe->complexity, youtubeVideoUrl: $recipe->youtube_video_url, notes: $recipe->notes,
            createdAt: $recipe->created_at->toIso8601String(), updatedAt: $recipe->updated_at->toIso8601String(),
            ingredients: $recipe->relationLoaded('ingredients')
                ? $recipe->getRelation('ingredients')->map(self::ingredient(...))->all() : [],
            instructions: $recipe->relationLoaded('instructions')
                ? $recipe->getRelation('instructions')->map(self::instruction(...))->all() : [],
            tags: $recipe->relationLoaded('tags') ? $recipe->getRelation('tags')->pluck('hashtag')->all() : [],
        );
    }

    public static function ingredient(Ingredient $item): IngredientData
    {
        return new IngredientData($item->position, $item->measure, $item->description);
    }

    public static function instruction(Instruction $item): InstructionData
    {
        return new InstructionData($item->position, $item->description);
    }
}
