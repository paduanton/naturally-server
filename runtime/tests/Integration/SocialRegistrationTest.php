<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\RegisterSocialAccount;
use App\Modules\Identity\Application\RegistrationConflict;
use App\Modules\Identity\Application\SocialRegistrationInput;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\DisplayName;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Domain\Username;
use App\Modules\Identity\Domain\VerifiedSocialRegistration;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SocialRegistrationTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';

    public function testVerifiedMailboxCreatesOnePasswordlessAccountWithItsSocialMethod(): void
    {
        $result = $this->app->make(RegisterSocialAccount::class)->handle($this->input(' USER@GMAIL.COM '));

        $user = User::query()->sole();
        $method = SocialAccount::query()->sole();
        self::assertSame($user->id, $result->actorId);
        self::assertSame($method->id, $result->methodId);
        self::assertSame($user->id, $method->user_id);
        self::assertSame(SocialProvider::Google, $method->provider);
        self::assertSame('new-subject', $method->provider_user_id);
        self::assertSame('user@gmail.com', $user->email);
        self::assertTrue($user->hasVerifiedEmail());
        self::assertNull($user->password);
    }

    public function testConflictingSocialMethodRollsBackTheNewAccount(): void
    {
        $owner = $this->createUserId();
        $db = $this->database->connection();
        $this->app->make('config')->set('database.connections.mysql_registration_peer', $db->getConfig());
        $peer = $this->app->make('db')->connection('mysql_registration_peer');
        $db->beforeExecuting(static function (string $query) use ($peer, $owner): void {
            if (str_starts_with(strtolower($query), 'insert into') && str_contains($query, 'social_accounts')) {
                $peer->table('social_accounts')->insert([
                    'user_id' => $owner,
                    'provider' => 'google',
                    'provider_user_id' => 'new-subject',
                ]);
            }
        });

        try {
            $this->app->make(RegisterSocialAccount::class)->handle($this->input());
            self::fail('A duplicate method was registered.');
        } catch (RegistrationConflict $conflict) {
            self::assertNull($conflict->getPrevious());
        } finally {
            $peer->disconnect();
        }
        self::assertSame($owner, User::query()->sole()->id);
        self::assertSame($owner, SocialAccount::query()->sole()->user_id);
    }

    public function testAnExistingEmailDoesNotBindOrMergeAnAccount(): void
    {
        $owner = $this->createUserId();
        User::query()->whereKey($owner)->update(['email' => 'user@gmail.com']);

        try {
            $this->app->make(RegisterSocialAccount::class)->handle($this->input());
            self::fail('An existing mailbox was claimed.');
        } catch (RegistrationConflict) {
            self::assertSame($owner, User::query()->sole()->id);
            self::assertSame(0, SocialAccount::query()->count());
        }
    }

    public function testNonDuplicateDatabaseFailureStillRollsBackTheAccount(): void
    {
        $db = $this->database->connection();
        $db->beforeExecuting(static function (string $query) use ($db): void {
            if (str_starts_with(strtolower($query), 'insert into') && str_contains($query, 'social_accounts')) {
                $db->table('users')->where('username', 'social_new')->update(['email' => null]);
            }
        });

        $this->assertSqlRejected(
            fn () => $this->app->make(RegisterSocialAccount::class)->handle($this->input()),
            1048,
        );
        self::assertSame(0, User::query()->count());
        self::assertSame(0, SocialAccount::query()->count());
    }

    #[DataProvider('untrustedMailbox')]
    public function testUntrustedOrChangedMailboxLeavesBothTablesEmpty(string $email, string $provider, bool $verified): void
    {
        try {
            $this->app->make(RegisterSocialAccount::class)->handle($this->input($email, $provider, $verified));
            self::fail('Unverified mailbox was claimed.');
        } catch (\DomainException) {
            self::assertSame(0, User::query()->count());
            self::assertSame(0, SocialAccount::query()->count());
        }
    }

    public static function untrustedMailbox(): iterable
    {
        yield 'changed email' => ['different@example.test', 'google', true];
        yield 'unverified Google mailbox' => ['user@gmail.com', 'google', false];
        yield 'Facebook profile email' => ['user@gmail.com', 'facebook', true];
        yield 'X profile email' => ['user@gmail.com', 'x', true];
    }

    #[DataProvider('invalidProofAge')]
    public function testExpiredOrFutureProofDoesNotWrite(int $offset): void
    {
        Date::setTestNow('2026-10-01T12:00:00Z');
        try {
            $this->app->make(RegisterSocialAccount::class)->handle($this->input(offset: $offset));
            self::fail('Proof with an invalid age was accepted.');
        } catch (OAuthDenied) {
            self::assertSame(0, User::query()->count());
            self::assertSame(0, SocialAccount::query()->count());
        } finally {
            Date::setTestNow();
        }
    }

    public static function invalidProofAge(): iterable
    {
        yield 'expired at the boundary' => [-600];
        yield 'future' => [1];
    }

    public function testUnknownProviderDoesNotWrite(): void
    {
        try {
            $this->app->make(RegisterSocialAccount::class)->handle($this->input(provider: 'unsupported'));
            self::fail('Unknown provider was accepted.');
        } catch (OAuthDenied) {
            self::assertSame(0, User::query()->count());
            self::assertSame(0, SocialAccount::query()->count());
        }
    }

    public function testProofAndValidatedInputRedactTheirDebugOutputAndRejectSerialization(): void
    {
        $input = $this->input();
        $registration = VerifiedSocialRegistration::fromIdentity(
            $input->proof->identityAt(Date::now()->getTimestamp()),
            DisplayName::fromString($input->name),
            Username::fromString($input->username),
            EmailAddress::fromString($input->email),
        );

        foreach ([$input, $input->proof, $registration] as $value) {
            $debug = print_r($value, true);
            self::assertStringNotContainsString('new-subject', $debug);
            self::assertStringNotContainsString('user@gmail.com', $debug);
            try {
                serialize($value);
                self::fail('Registration proof was serialized.');
            } catch (\LogicException $exception) {
                self::assertStringNotContainsString('new-subject', $exception->getMessage());
            }
        }
    }

    private function input(
        string $email = 'user@gmail.com',
        string $provider = 'google',
        bool $verified = true,
        int $offset = 0,
    ): SocialRegistrationInput {
        return new SocialRegistrationInput('New Person', 'social_new', $email, new SocialRegistrationProof(
            $provider, 'new-subject', 'user@gmail.com', $verified, Date::now()->getTimestamp() + $offset,
        ));
    }
}
