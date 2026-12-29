<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Domain;

use InvalidArgumentException;
use ValueError;

final readonly class RecipeContent
{
    public string $title;
    public string $description;
    public RecipeCategory $category;
    public MealType $mealType;
    public string $yields;
    public ?string $notes;

    public function __construct(
        string $title,
        string $description,
        public int $cookingTimeSeconds,
        string $category,
        string $mealType,
        string $yields,
        public int $cost,
        public int $complexity,
        public ?string $youtubeVideoUrl = null,
        ?string $notes = null,
    ) {
        $this->title = RecipeText::required($title, 255);
        $this->description = RecipeText::required($description, 65535);
        $this->notes = $notes === null || trim($notes) === '' ? null : RecipeText::required($notes, 65535);
        if ($cookingTimeSeconds < 0 || $cookingTimeSeconds > 4294967295 ||
            $cost < 1 || $cost > 5 || $complexity < 1 || $complexity > 5) {
            throw new InvalidArgumentException('Recipe bounds are invalid.');
        }
        try {
            $this->category = RecipeCategory::from($category);
            $this->mealType = MealType::from($mealType);
        } catch (ValueError) {
            throw new InvalidArgumentException('Unknown recipe classification.');
        }
        if (!preg_match('/\A(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,2}))?\z/D', $yields, $parts)) {
            throw new InvalidArgumentException('Invalid recipe yield.');
        }
        $fraction = str_pad($parts[2] ?? '', 2, '0');
        if ($parts[1] === '0' && $fraction === '00') {
            throw new InvalidArgumentException('Recipe yield must be positive.');
        }
        $this->yields = $parts[1].'.'.$fraction;
        if ($youtubeVideoUrl !== null && (strlen($youtubeVideoUrl) > 2048 ||
            preg_match('/[\x00-\x20\x7F]/', $youtubeVideoUrl) ||
            !YoutubeUrl::isValid($youtubeVideoUrl))) {
            throw new InvalidArgumentException('Invalid recipe video URL.');
        }
    }

}
