<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Recipes\Application\ReadRecipe;
use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class PublicRecipeReadTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testPublicReadReturnsOnlyAnActiveRecipeAndPublicAuthorSnapshot(): void
    {
        $owner = $this->createUserId();
        $recipe = Recipe::factory()->forAuthor($owner)->create();
        $reader = $this->app->make(ReadRecipe::class);
        $result = $reader->handle($recipe->id);
        self::assertSame($recipe->id, $result->id);
        self::assertSame($owner, $result->author->id);
        self::assertSame(['id', 'name', 'username'], array_keys(get_object_vars($result->author)));
        self::assertNull($reader->handle(PHP_INT_MAX));
        self::assertNull($reader->handle(0));
        $recipe->delete();
        self::assertNull($reader->handle($recipe->id));
    }

    public function testADeletedAuthorHidesTheRecipeWithoutCreatingAnySession(): void
    {
        $owner = $this->createUserId();
        $recipe = Recipe::factory()->forAuthor($owner)->create();
        $this->database->connection()->table('users')->where('id', $owner)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        self::assertNull($this->app->make(ReadRecipe::class)->handle($recipe->id));
        self::assertSame(0, $this->database->connection()->table('sessions')->count());
    }
}
