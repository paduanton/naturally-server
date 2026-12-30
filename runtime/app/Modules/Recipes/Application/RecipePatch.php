<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Recipes\Domain\RecipeContent;
use InvalidArgumentException;

final readonly class RecipePatch
{
    private const INTEGERS = ['cooking_time_seconds', 'cost', 'complexity'];
    private const STRINGS = ['title', 'description', 'category', 'meal_type', 'yields', 'youtube_video_url', 'notes'];

    public function __construct(private array $changes)
    {
        if ($changes === []) { throw new InvalidArgumentException('Empty recipe change.'); }
        foreach ($changes as $field => $value) {
            $integer = in_array($field, self::INTEGERS, true);
            $optionalNull = $value === null && in_array($field, ['youtube_video_url', 'notes'], true);
            if ((!$integer && !in_array($field, self::STRINGS, true)) ||
                ($integer && !is_int($value)) || (!$integer && !is_string($value) && !$optionalNull)) {
                throw new InvalidArgumentException('Invalid recipe change.');
            }
        }
    }

    public function apply(RecipeData $current): RecipeContent
    {
        $data = array_replace([
            'title' => $current->title, 'description' => $current->description,
            'cooking_time_seconds' => $current->cookingTimeSeconds, 'category' => $current->category,
            'meal_type' => $current->mealType, 'yields' => $current->yields, 'cost' => $current->cost,
            'complexity' => $current->complexity, 'youtube_video_url' => $current->youtubeVideoUrl, 'notes' => $current->notes,
        ], $this->changes);

        return (new RecipeInput($data['title'], $data['description'], $data['cooking_time_seconds'],
            $data['category'], $data['meal_type'], $data['yields'], $data['cost'], $data['complexity'],
            $data['youtube_video_url'], $data['notes']))->content();
    }
}
