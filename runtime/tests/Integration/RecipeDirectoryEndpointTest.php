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
final class RecipeDirectoryEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testEmptyCollectionsAndFilteredPagesArePublicAndBounded(): void
    {
        $empty = $this->browser('GET', '/api/v1/recipes')->assertOk()->assertExactJson([
            'data' => [], 'meta' => ['page' => 1, 'per_page' => 20, 'has_more' => false],
        ]);
        self::assertSame([], $empty->headers->getCookies());
        $owner = $this->createUserId();
        $first = Recipe::factory()->forAuthor($owner)->create(['title' => 'Literal %_! grain']);
        Recipe::factory()->count(3)->forAuthor($owner)->create();
        $this->browser('GET', '/api/v1/recipes?'.http_build_query(['q' => '%_!', 'per_page' => '1']))
            ->assertOk()->assertJsonPath('data.0.id', $first->id)->assertJsonPath('meta.has_more', false);
        $this->browser('GET', '/api/v1/recipes?per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', true);
        $this->browser('HEAD', '/api/v1/recipes')->assertOk()->assertContent('');
        self::assertSame(0, $this->database->connection()->table('sessions')->count());
    }

    public function testAmbiguousUnknownAndNoncanonicalQueriesAreRejected(): void
    {
        foreach (['page=1&page=2', '%70age=1&page=2', 'page[]=1', 'page=01', 'page=%201',
            'per_page=101', 'sort=deleted_at', 'user_id=1', 'author_id=9223372036854775808',
            'q=%GG', 'q=line%0A', 'category=unknown'] as $query) {
            $this->browser('GET', '/api/v1/recipes?'.$query)->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
        }
    }

    public function testListAndDetailShareTheSameIpReadBudget(): void
    {
        $recipe = Recipe::factory()->forAuthor($this->createUserId())->create();
        $this->browser('GET', '/api/v1/recipes')->assertOk();
        $this->consumeRateLimit('recipes-read', 119);
        $this->browser('GET', '/api/v1/recipes/'.$recipe->id)->assertStatus(429)->assertHeader('Retry-After');
        self::assertSame(0, $this->database->connection()->table('sessions')->count());
    }
}
