<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeReferenceEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testReferenceListsMatchTheExistingVocabularyWithoutSqlOrSessions(): void
    {
        $connection = $this->database->connection();
        $connection->enableQueryLog();
        try {
            $categories = $this->browser('GET', '/api/v1/recipes/categories')->assertOk();
            self::assertCount(19, $categories->json('data'));
            self::assertContains('quick-and-easy', $categories->json('data'));
            $this->browser('GET', '/api/v1/recipes/meal-types')->assertOk()->assertExactJson([
                'data' => ['breakfast', 'brunch', 'dessert', 'dinner', 'lunch', 'other'],
            ]);
            self::assertSame(0, count($connection->getQueryLog()));
        } finally { $connection->disableQueryLog(); }
        self::assertSame([], $categories->headers->getCookies());
        $this->browser('HEAD', '/api/v1/recipes/categories')->assertOk()->assertContent('');
        $this->browser('GET', '/api/v1/recipes/meal-types?include=private')->assertUnprocessable();
    }
}
