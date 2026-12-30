<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Recipes\Domain\RecipeContent;

final readonly class RecipeInput
{
    public function __construct(
        public string $title,
        public string $description,
        public int $cookingTimeSeconds,
        public string $category,
        public string $mealType,
        public string $yields,
        public int $cost,
        public int $complexity,
        public ?string $youtubeVideoUrl = null,
        public ?string $notes = null,
    ) {}

    public function content(): RecipeContent
    {
        return new RecipeContent(
            $this->title, $this->description, $this->cookingTimeSeconds, $this->category,
            $this->mealType, $this->yields, $this->cost, $this->complexity,
            $this->youtubeVideoUrl, $this->notes,
        );
    }
}
