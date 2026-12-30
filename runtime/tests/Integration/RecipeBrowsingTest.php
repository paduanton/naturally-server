<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Recipes\Application\BrowseRecipes;
use App\Modules\Recipes\Application\RecipeQueryInput;
use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeBrowsingTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testEmptyAndPaginatedReadsHaveBoundedStableResultsAndBatchAuthors(): void
    {
        $case = $this->app->make(BrowseRecipes::class);
        self::assertSame([], $case->handle(new RecipeQueryInput())->items);
        $owner = $this->createUserId();
        $recipes = Recipe::factory()->count(23)->forAuthor($owner)->create();
        $connection = $this->database->connection();
        $connection->enableQueryLog();
        try {
            $page = $case->handle(new RecipeQueryInput(sort: 'created_at'));
            $queries = count($connection->getQueryLog());
        } finally { $connection->disableQueryLog(); }
        self::assertCount(20, $page->items);
        self::assertTrue($page->hasMore);
        self::assertSame($recipes->first()->id, $page->items[0]->id);
        self::assertLessThanOrEqual(3, $queries);
        $last = $case->handle(new RecipeQueryInput(page: 2, sort: 'created_at'));
        self::assertCount(3, $last->items);
        self::assertFalse($last->hasMore);
        self::assertSame(0, $connection->table('sessions')->count());
    }

    public function testLiteralSearchCombinesFiltersAndNeverIncludesDeletedRecipesOrAuthors(): void
    {
        $owner = $this->createUserId();
        $matching = Recipe::factory()->forAuthor($owner)->create(['title' => 'Grain %_! bread', 'category' => 'healthy', 'meal_type' => 'lunch']);
        Recipe::factory()->forAuthor($owner)->create(['title' => 'Grain arbitrary bread']);
        $hidden = Recipe::factory()->forAuthor($owner)->create(['title' => 'Grain %_! hidden']);
        $hidden->delete();
        $otherOwner = $this->createUserId();
        Recipe::factory()->forAuthor($otherOwner)->create(['title' => 'Grain %_! orphan']);
        $this->database->connection()->table('users')->where('id', $otherOwner)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $case = $this->app->make(BrowseRecipes::class);
        $page = $case->handle(new RecipeQueryInput(query: '%_!', category: 'healthy', mealType: 'lunch', authorId: $owner));
        self::assertSame([$matching->id], array_map(static fn ($recipe): int => $recipe->id, $page->items));
        self::assertSame([], $case->handle(new RecipeQueryInput(query: '%_!', mealType: 'breakfast'))->items);
    }
}
