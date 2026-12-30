<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeDetailGraphTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testDetailIncludesOrderedCollectionsWhileTheDirectoryKeepsBoundedQueries(): void
    {
        $recipe = Recipe::factory()->forAuthor($this->createUserId())->create();
        $db = $this->database->connection();
        $db->table('ingredients')->insert([
            ['recipe_id' => $recipe->id, 'position' => 2, 'measure' => '2 cups', 'description' => 'Water'],
            ['recipe_id' => $recipe->id, 'position' => 1, 'measure' => '1 cup', 'description' => 'Grain'],
        ]);
        $db->table('instructions')->insert([
            ['recipe_id' => $recipe->id, 'position' => 2, 'description' => 'Serve.'],
            ['recipe_id' => $recipe->id, 'position' => 1, 'description' => 'Cook.'],
        ]);
        $last = $db->table('tags')->insertGetId(['hashtag' => 'Warm']);
        $first = $db->table('tags')->insertGetId(['hashtag' => 'Grain']);
        $recipe->tags()->attach([$last, $first]);
        $db->enableQueryLog();
        try {
            $this->browser('GET', '/api/v1/recipes/'.$recipe->id)->assertOk()
                ->assertJsonPath('data.ingredients.0.description', 'Grain')
                ->assertJsonPath('data.instructions.0.description', 'Cook.')
                ->assertJsonPath('data.tags', ['Grain', 'Warm'])
                ->assertJsonMissingPath('data.author.email');
            self::assertLessThanOrEqual(5, count($db->getQueryLog()));
            $db->flushQueryLog();
            $this->browser('GET', '/api/v1/recipes')->assertOk()->assertJsonMissingPath('data.0.ingredients');
            self::assertLessThanOrEqual(2, count($db->getQueryLog()));
        } finally { $db->disableQueryLog(); }
        self::assertSame(0, $db->table('sessions')->count());
    }
}
