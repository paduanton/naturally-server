<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\AuthorSelection;
use App\Modules\Identity\Application\PublicAuthorReader;
use App\Modules\Recipes\Application\PublicRecipeReader;
use App\Modules\Recipes\Application\RecipeData;
use App\Modules\Recipes\Application\RecipePage;
use App\Modules\Recipes\Domain\RecipeSelection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class MysqlPublicRecipeReader implements PublicRecipeReader
{
    public function __construct(private PublicAuthorReader $authors) {}

    public function find(int $id): ?RecipeData
    {
        $recipe = $this->query()->find($id);
        if ($recipe === null) {
            return null;
        }
        $authors = $this->authors->byIds(new AuthorSelection([$recipe->user_id]));

        return $authors === [] ? null : RecipeProjection::data($recipe, $authors[0]);
    }

    public function page(RecipeSelection $selection): RecipePage
    {
        $query = $this->query();
        if ($selection->query !== '') {
            $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $selection->query);
            $query->whereRaw("title LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
        }
        if ($selection->category !== null) { $query->where('category', $selection->category->value); }
        if ($selection->mealType !== null) { $query->where('meal_type', $selection->mealType->value); }
        if ($selection->authorId !== null) { $query->where('user_id', $selection->authorId); }
        if ($selection->tag !== null) {
            $query->whereHas('tags', static fn (Builder $tags) => $tags->where('hashtag', $selection->tag));
        }
        $descending = str_starts_with($selection->sort, '-');
        $column = $descending ? substr($selection->sort, 1) : $selection->sort;
        $direction = $descending ? 'desc' : 'asc';
        $rows = $query->orderBy($column, $direction)->orderBy('id', $direction)
            ->offset(($selection->page - 1) * $selection->perPage)->limit($selection->perPage + 1)->get();
        $selected = $rows->take($selection->perPage);
        $authors = $this->authors->byIds(new AuthorSelection($selected->pluck('user_id')->unique()->values()->all()));
        $byId = [];
        foreach ($authors as $author) { $byId[$author->id] = $author; }
        $items = [];
        foreach ($selected as $recipe) {
            if (isset($byId[$recipe->user_id])) {
                $items[] = RecipeProjection::data($recipe, $byId[$recipe->user_id]);
            }
        }

        return new RecipePage($items, $selection->page, $selection->perPage, $rows->count() > $selection->perPage);
    }

    private function query(): Builder
    {
        return Recipe::query()->whereIn('user_id', DB::table('users')->whereNull('deleted_at')->select('id'));
    }
}
