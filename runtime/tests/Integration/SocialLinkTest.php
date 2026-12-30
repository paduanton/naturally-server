<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\LinkSocialAccount;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialIdentityConflict;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SocialLinkTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';

    public function testExplicitLinkIsIdempotentAndNeverMergesByEmail(): void
    {
        $actor = $this->actor();
        $other = User::factory()->create();
        $email = User::findOrFail($actor->actorId)->email;
        $identity = SocialIdentity::fromProvider(SocialProvider::Google, '000Opaque', $other->email, true);
        $linker = $this->app->make(LinkSocialAccount::class);

        $first = $linker->handle($actor, $identity);
        $laterSession = $this->saveSession($actor->actorId);
        $again = $linker->handle($actor, $identity);

        self::assertEquals($first, $again);
        $stored = SocialAccount::findOrFail($first->id);
        self::assertSame($actor->actorId, $stored->user_id);
        self::assertSame('000Opaque', $stored->getRawOriginal('provider_user_id'));
        self::assertSame(['id', 'provider', 'linkedAt'], array_keys(get_object_vars($first)));
        self::assertSame($email, User::findOrFail($actor->actorId)->email);
        self::assertSame(1, SocialAccount::query()->count());
        self::assertNotNull($this->database->connection()->table('sessions')->find($laterSession));
    }

    #[DataProvider('existingOwners')]
    public function testOwnedIdentityCannotBeTransferred(bool $deleteOwner): void
    {
        $actor = $this->actor();
        $owner = User::factory()->create();
        $link = SocialAccount::factory()->forUser($owner->id)->create(['provider_user_id' => 'reserved-identity']);
        if ($deleteOwner) {
            $owner->delete();
        }
        $identity = SocialIdentity::fromProvider(SocialProvider::Google, 'reserved-identity', null, false);
        $otherSession = $this->saveSession($actor->actorId);

        try {
            $this->app->make(LinkSocialAccount::class)->handle($actor, $identity);
            self::fail('Another account’s identity was transferred.');
        } catch (SocialIdentityConflict) {
            self::assertSame($owner->id, $link->fresh()->user_id);
            self::assertNotNull($this->database->connection()->table('sessions')->find($otherSession));
        }
    }

    public static function existingOwners(): iterable
    {
        yield 'active account' => [false];
        yield 'soft-deleted account' => [true];
    }

    public function testUniqueConstraintRaceLeavesTheOtherAccountsLinkAndSessionsIntact(): void
    {
        $actor = $this->actor();
        $owner = User::factory()->create();
        $subject = 'link-committed-while-inserting';
        $identity = SocialIdentity::fromProvider(SocialProvider::Google, $subject, null, false);
        $otherSession = $this->saveSession($actor->actorId);
        $db = $this->database->connection();

        $this->app->make('config')->set('database.connections.mysql_link_peer', $db->getConfig());
        $peer = $this->app->make('db')->connection('mysql_link_peer');
        $db->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $db->beforeExecuting(static function (string $query) use ($peer, $owner, $subject): void {
            if (str_starts_with(strtolower($query), 'insert into') && str_contains($query, 'social_accounts')) {
                $peer->table('social_accounts')->insert([
                    'user_id' => $owner->id,
                    'provider' => 'google',
                    'provider_user_id' => $subject,
                ]);
            }
        });

        try {
            $this->app->make(LinkSocialAccount::class)->handle($actor, $identity);
            self::fail('Another account’s concurrently inserted identity was accepted.');
        } catch (SocialIdentityConflict) {
            $link = SocialAccount::query()->sole();
            self::assertSame($owner->id, $link->user_id);
            self::assertNotNull($db->table('sessions')->find($actor->sessionId()));
            self::assertNotNull($db->table('sessions')->find($otherSession));
        } finally {
            $peer->disconnect();
        }
    }

    public function testLinkAndSessionRevocationRollbackTogether(): void
    {
        $actor = $this->actor();
        $db = $this->database->connection();
        $otherOwnedSession = $this->saveSession($actor->actorId);
        $foreignSession = $this->saveSession(User::factory()->create()->id);
        $identity = SocialIdentity::fromProvider(SocialProvider::X, 'new-identity', null, false);
        $linker = $this->app->make(LinkSocialAccount::class);

        $db->beginTransaction();
        try {
            $linker->handle($actor, $identity);
            self::assertNull($db->table('sessions')->find($otherOwnedSession));
            self::assertSame(1, SocialAccount::query()->where('user_id', $actor->actorId)->count());
        } finally {
            $db->rollBack();
        }

        self::assertNotNull($db->table('sessions')->find($otherOwnedSession));
        self::assertSame(0, SocialAccount::query()->where('user_id', $actor->actorId)->count());

        $linker->handle($actor, $identity);
        self::assertNull($db->table('sessions')->find($otherOwnedSession));
        self::assertNotNull($db->table('sessions')->find($actor->sessionId()));
        self::assertNotNull($db->table('sessions')->find($foreignSession));
    }

    public function testRevokedActorCannotBindIdentity(): void
    {
        $actor = $this->actor();
        $this->database->connection()->table('sessions')->where('id', $actor->sessionId())->delete();
        $identity = SocialIdentity::fromProvider(SocialProvider::Google, 'new-identity', null, false);

        $this->expectException(InactiveSession::class);
        $this->app->make(LinkSocialAccount::class)->handle($actor, $identity);
    }

    private function actor(): SessionActor
    {
        $user = User::factory()->create();
        $this->app->make('auth')->guard('web')->login($user);
        $session = $this->app->make('session')->driver();
        $session->save();

        return new SessionActor($user->id, $session->getId());
    }

    private function saveSession(int $userId): string
    {
        $id = bin2hex(random_bytes(20));
        $this->database->connection()->table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time(),
        ]);

        return $id;
    }
}
