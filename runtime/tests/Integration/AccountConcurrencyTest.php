<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Process;
use Tests\Support\DatabaseTestCase;

// Child-process coverage remains separate from the application report.
#[CoversNothing]
final class AccountConcurrencyTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';

    /** @param list<int> $userIds */
    private function race(array $userIds, #[\SensitiveParameter] array $inputs, array $expected = ["WAITING\nACCEPTED", "WAITING\nREJECTED"]): void
    {
        $db = $this->database->connection();
        $workers = [];

        try {
            $db->beginTransaction();
            $db->table('users')->whereIn('id', $userIds)->orderBy('id')->lockForUpdate()->get(['id']);

            foreach ($inputs as $input) {
                $worker = new Process(
                    [PHP_BINARY, dirname(__DIR__).'/Support/account-worker.php'],
                    dirname(__DIR__, 2),
                    input: json_encode($input + ['prefix' => $db->getTablePrefix()], JSON_THROW_ON_ERROR),
                    timeout: 20,
                );
                $workers[] = $worker;
                $worker->start();
            }

            foreach ($workers as $worker) {
                while (!str_starts_with($worker->getOutput(), "WAITING\n") && $worker->isRunning()) {
                    $worker->checkTimeout();
                    usleep(10000);
                }
                self::assertTrue(str_starts_with($worker->getOutput(), "WAITING\n"), 'Account operation missed transaction barrier.');
            }

            $db->commit();
            $outcomes = [];
            foreach ($workers as $worker) {
                $worker->wait();
                self::assertTrue($worker->isSuccessful(), 'Account worker failed.');
                $outcomes[] = trim($worker->getOutput());
            }
            sort($outcomes);
            self::assertSame($expected, $outcomes);
        } finally {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    public function testOverlappingRestorationsConsumeExactlyOneProof(): void
    {
        $user = User::factory()->create();
        $user->delete();
        $token = $this->app->make(\App\Modules\Identity\Infrastructure\RestorationTokenRepository::class)->create($user);
        $passwords = [bin2hex(random_bytes(24)), bin2hex(random_bytes(24))];
        $this->race([$user->id], array_map(static fn ($password) => ['action' => 'restore', 'email' => $user->email, 'token' => $token, 'password' => $password], $passwords));
        $restored = User::findOrFail($user->id);
        self::assertCount(1, array_filter($passwords, fn ($password) => $this->app->make('hash')->check($password, $restored->password)));
        self::assertSame(0, $this->database->connection()->table('account_restoration_tokens')->count());
    }

    public function testEmailChangeAndDeletionCannotBothUseTheSameRevokedSession(): void
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['password' => $password]);
        $this->app->make('auth')->guard('web')->login($user);
        $session = $this->app->make('session')->driver();
        $session->save();
        $next = 'race@example.test';
        $common = ['actor' => $user->id, 'session' => $session->getId()];
        $this->race([$user->id], [['action' => 'email', 'email' => $next] + $common, ['action' => 'delete'] + $common]);
        $result = User::withTrashed()->findOrFail($user->id);
        self::assertNotSame($result->trashed(), $result->email === $next);
        self::assertSame(0, $this->database->connection()->table('sessions')->where('user_id', $user->id)->count());
    }

    public function testOverlappingSingleSessionRevocationsAreIdempotentAndIsolated(): void
    {
        $user = User::factory()->create();
        $this->app->make('auth')->guard('web')->login($user);
        $session = $this->app->make('session')->driver(); $session->save();
        $db = $this->database->connection();
        $target = bin2hex(random_bytes(20)); $foreign = bin2hex(random_bytes(20));
        $other = User::factory()->create();
        $db->table('sessions')->insert([
            ['id' => $target, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => $foreign, 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $input = ['action' => 'session-revoke', 'actor' => $user->id, 'session' => $session->getId(), 'reference' => \App\Modules\Identity\Infrastructure\Persistence\SessionReferenceEncoder::encode($user->id, $target)];
        $this->race([$user->id], [$input, $input], ["WAITING\nACCEPTED", "WAITING\nACCEPTED"]);
        self::assertNull($db->table('sessions')->find($target));
        self::assertNotNull($db->table('sessions')->find($session->getId()));
        self::assertNotNull($db->table('sessions')->find($foreign));
    }

    public function testOverlappingSocialUnlinksLeaveOneLoginMethod(): void
    {
        $user = User::factory()->socialOnly()->create();
        $this->app->make('auth')->guard('web')->login($user);
        $session = $this->app->make('session')->driver();
        $session->save();

        $first = SocialAccount::factory()->forUser($user->id)->forProvider(SocialProvider::Google)->create();
        $second = SocialAccount::factory()->forUser($user->id)->forProvider(SocialProvider::Facebook)->create();
        $input = ['action' => 'social-remove', 'actor' => $user->id, 'session' => $session->getId()];
        $this->race([$user->id], [
            $input + ['account' => $first->id],
            $input + ['account' => $second->id],
        ]);

        $db = $this->database->connection();
        self::assertSame(1, $db->table('social_accounts')->where('user_id', $user->id)->count());
        self::assertNotNull($db->table('sessions')->find($session->getId()));
    }

    public function testOverlappingSocialLinksOwnOneIdentity(): void
    {
        $users = User::factory()->count(2)->create();
        $db = $this->database->connection();
        $subject = bin2hex(random_bytes(16));
        $inputs = [];
        $otherSessions = [];
        foreach ($users as $user) {
            $current = bin2hex(random_bytes(20));
            $other = bin2hex(random_bytes(20));
            $session = ['user_id' => $user->id, 'payload' => '', 'last_activity' => time()];
            $db->table('sessions')->insert([['id' => $current] + $session, ['id' => $other] + $session]);
            $inputs[] = [
                'action' => 'social-link',
                'actor' => $user->id,
                'session' => $current,
                'subject' => $subject,
            ];
            $otherSessions[$user->id] = $other;
        }

        $this->race($users->modelKeys(), $inputs);

        $links = $db->table('social_accounts')->where('provider', 'google')->where('provider_user_id', $subject)->get();
        self::assertCount(1, $links);
        $winner = $links->first()->user_id;
        self::assertContains($winner, $users->modelKeys());
        foreach ($inputs as $input) {
            self::assertNotNull($db->table('sessions')->find($input['session']));
            self::assertSame($input['actor'] !== $winner, $db->table('sessions')->find($otherSessions[$input['actor']]) !== null);
        }
    }
}
