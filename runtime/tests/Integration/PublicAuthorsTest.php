<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\AuthorSelection;
use App\Modules\Identity\Application\PublicAuthorReader;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class PublicAuthorsTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';

    public function testAuthorsAreBoundedPublicSnapshotsAndExcludeDeletedOwners(): void
    {
        $visible = User::factory()->create();
        $deleted = User::factory()->create();
        $deleted->delete();
        $reader = $this->app->make(PublicAuthorReader::class);
        $authors = $reader->byIds(new AuthorSelection([$visible->id, $deleted->id, $visible->id, PHP_INT_MAX]));
        self::assertCount(1, $authors);
        self::assertSame(['id' => $visible->id, 'name' => $visible->name, 'username' => $visible->username], get_object_vars($authors[0]));
        self::assertSame([], $reader->byIds(new AuthorSelection([])));
    }

    public function testInvalidSelectionsFailBeforeTheRead(): void
    {
        foreach ([[0], [-1], ['1'], [true], range(1, 101)] as $ids) {
            try {
                new AuthorSelection($ids);
                self::fail('Invalid author selection accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame([3, 1], (new AuthorSelection([3, 1, 3]))->ids);
    }
}
