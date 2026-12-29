<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

final readonly class RecipePage
{
    /** @param list<RecipeData> $items */
    public function __construct(public array $items, public int $page, public int $perPage, public bool $hasMore) {}
}
