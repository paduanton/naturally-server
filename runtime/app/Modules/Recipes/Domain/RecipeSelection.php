<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Domain;

use InvalidArgumentException;
use ValueError;

final readonly class RecipeSelection
{
    public string $query;
    public ?RecipeCategory $category;
    public ?MealType $mealType;
    public ?string $tag;

    public function __construct(
        public int $page = 1,
        public int $perPage = 20,
        public string $sort = '-created_at',
        string $query = '',
        ?string $category = null,
        ?string $mealType = null,
        public ?int $authorId = null,
        ?string $tag = null,
    ) {
        if ($page < 1 || $page > 10000 || $perPage < 1 || $perPage > 100 ||
            !in_array($sort, ['-created_at', 'created_at', 'title', '-title'], true) ||
            ($authorId !== null && $authorId < 1)) {
            throw new InvalidArgumentException('Invalid recipe selection.');
        }
        if (preg_match('//u', $query) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $query) ||
            mb_strlen($query, 'UTF-8') > 100) {
            throw new InvalidArgumentException('Invalid recipe search.');
        }
        $this->query = trim($query);
        try {
            $this->category = $category === null ? null : RecipeCategory::from($category);
            $this->mealType = $mealType === null ? null : MealType::from($mealType);
        } catch (ValueError) {
            throw new InvalidArgumentException('Unknown recipe classification.');
        }
        $this->tag = $tag === null ? null : trim($tag);
        if ($this->tag !== null && ($this->tag === '' || preg_match('//u', $this->tag) !== 1 ||
            mb_strlen($this->tag, 'UTF-8') > 100 || preg_match('/[\x00-\x1F\x7F]/', $this->tag))) {
            throw new InvalidArgumentException('Invalid recipe tag.');
        }
    }
}
