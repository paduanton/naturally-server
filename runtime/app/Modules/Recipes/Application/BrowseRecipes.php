<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

final readonly class BrowseRecipes
{
    public function __construct(private PublicRecipeReader $recipes) {}

    public function handle(RecipeQueryInput $input): RecipePage
    {
        return $this->recipes->page($input->selection());
    }
}
