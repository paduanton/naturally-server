<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SessionAuthorization;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SessionAuthorizationTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';

    public function testPublicSessionContractAuthorizesOnlyAnActiveOwnerInsideTheTransaction(): void
    {
        $owner = $this->createUserId();
        $foreign = $this->createUserId();
        $session = bin2hex(random_bytes(20));
        $connection = $this->database->connection();
        $connection->table('sessions')->insert([
            'id' => $session, 'user_id' => $owner, 'payload' => '', 'last_activity' => Date::now()->getTimestamp(),
        ]);
        $authorization = $this->app->make(SessionAuthorization::class);
        $connection->transaction(fn () => $authorization->lock(new SessionActor($owner, $session)));
        foreach ([new SessionActor($foreign, $session), new SessionActor($owner, bin2hex(random_bytes(20)))] as $actor) {
            try {
                $connection->transaction(fn () => $authorization->lock($actor));
                self::fail('A foreign or missing session was accepted.');
            } catch (InactiveSession) {
                self::assertTrue(true);
            }
        }
        $connection->table('sessions')->where('id', $session)->update(['last_activity' => Date::now()->subHours(3)->getTimestamp()]);
        $this->expectException(InactiveSession::class);
        $connection->transaction(fn () => $authorization->lock(new SessionActor($owner, $session)));
    }

    public function testSessionAuthorizationRequiresTheCallersTransaction(): void
    {
        $authorization = $this->app->make(SessionAuthorization::class);
        $this->expectException(\LogicException::class);
        $authorization->lock(new SessionActor($this->createUserId(), bin2hex(random_bytes(20))));
    }
}
