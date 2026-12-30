<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

use App\Modules\Recipes\Domain\RecipeSelection;

final readonly class RecipeQueryInput
{
    public function __construct(
        public int $page = 1,
        public int $perPage = 20,
        public string $sort = '-created_at',
        public string $query = '',
        public ?string $category = null,
        public ?string $mealType = null,
        public ?int $authorId = null,
        public ?string $tag = null,
    ) {}

    public function selection(): RecipeSelection
    {
        return new RecipeSelection($this->page, $this->perPage, $this->sort, $this->query,
            $this->category, $this->mealType, $this->authorId, $this->tag);
    }
}
