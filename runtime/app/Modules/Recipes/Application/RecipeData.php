<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Identity\Application\PublicProfileData;

final readonly class RecipeData
{
    /**
     * @param list<IngredientData> $ingredients
     * @param list<InstructionData> $instructions
     * @param list<string> $tags
     */
    public function __construct(
        public int $id,
        public PublicProfileData $author,
        public string $title,
        public string $description,
        public int $cookingTimeSeconds,
        public string $category,
        public string $mealType,
        public string $yields,
        public int $cost,
        public int $complexity,
        public ?string $youtubeVideoUrl,
        public ?string $notes,
        public string $createdAt,
        public string $updatedAt,
        public array $ingredients = [],
        public array $instructions = [],
        public array $tags = [],
    ) {}
}
