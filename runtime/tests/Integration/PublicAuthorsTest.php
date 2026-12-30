<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\ActiveAccountLock;
use App\Modules\Identity\Application\AuthorSelection;
use App\Modules\Identity\Application\PublicAuthorReader;
use App\Modules\Identity\Infrastructure\Persistence\User;
use LogicException;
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

    public function testActiveAccountLockRequiresTheCallersTransaction(): void
    {
        $accounts = $this->app->make(ActiveAccountLock::class);
        $this->expectException(LogicException::class);
        $accounts->exists($this->createUserId());
    }

    public function testActiveAccountLockProtectsTheVisibleRowUntilCommit(): void
    {
        $active = $this->createUserId();
        $removed = User::factory()->create();
        $removed->delete();

        $database = $this->database->connection();
        $accounts = $this->app->make(ActiveAccountLock::class);
        $connections = $this->app->make('db');
        $this->app->make('config')->set('database.connections.authorWrite', $database->getConfig());
        $writer = $connections->connection('authorWrite');
        $writer->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $update = static fn () => $writer->table('users')->where('id', $active)->update(['name' => 'Updated author']);

        try {
            $database->transaction(function () use ($accounts, $active, $removed, $update): void {
                self::assertTrue($accounts->exists($active));
                self::assertFalse($accounts->exists($removed->id));
                self::assertFalse($accounts->exists(PHP_INT_MAX));
                $this->assertSqlRejected($update, 1205);
            });
            self::assertSame(1, $update());
        } finally {
            $connections->purge('authorWrite');
        }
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
