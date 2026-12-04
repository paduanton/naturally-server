<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\OAuthClock;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Modules\Identity\Domain\MailboxVerification;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\RedisEnrollmentChallenges;
use App\Shared\Infrastructure\RuntimeApplicationFactory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class EnrollmentChallengeTest extends TestCase
{
    /** @var list<string> */
    private array $keys = [];

    public function createApplication(): Application
    {
        $app = RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
        $app->make(Kernel::class)->bootstrap();
        if (!$app->environment('testing')) {
            throw new \RuntimeException('Enrollment challenges require the isolated testing environment.');
        }

        return $app;
    }

    protected function tearDown(): void
    {
        try {
            Date::setTestNow();
            foreach ($this->keys as $key) {
                Redis::connection('cache')->del($key);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_record_is_encrypted_and_inherits_the_original_registration_deadline(): void
    {
        $now = Date::now()->toImmutable();
        Date::setTestNow($now);
        $fixture = $this->fixture(530);
        $this->store()->issue($fixture['context'], $fixture['claim'], $fixture['token']);

        $redis = Redis::connection('cache');
        $payload = $redis->get($fixture['key']);
        self::assertIsString($payload);
        self::assertGreaterThan(0, $redis->ttl($fixture['key']));
        self::assertLessThanOrEqual(70, $redis->ttl($fixture['key']));
        foreach ([$fixture['context']->sessionId(), $fixture['subject'], $fixture['token']->reveal(), 'person@example.test'] as $value) {
            self::assertFalse(str_contains($fixture['key'], $value));
            self::assertFalse(str_contains($payload, $value));
        }
        $grant = $this->store()->consume($fixture['context'], $fixture['proof'], $fixture['token']);
        self::assertSame('person@example.test', $grant->email()->value);
        self::assertSame(1, $redis->exists($fixture['key']));
    }

    public function test_mismatches_preserve_the_challenge_for_the_original_session_and_identity(): void
    {
        $fixture = $this->fixture();
        $store = $this->store();
        $store->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        $wrong = [
            [new OAuthContext(bin2hex(random_bytes(20)), null), $fixture['proof'], $fixture['token']],
            [new OAuthContext($fixture['context']->sessionId(), 1), $fixture['proof'], $fixture['token']],
            [$fixture['context'], new SocialRegistrationProof('x', $fixture['subject'], null, false, $fixture['issuedAt']), $fixture['token']],
            [$fixture['context'], new SocialRegistrationProof('facebook', 'different-subject', null, false, $fixture['issuedAt']), $fixture['token']],
            [$fixture['context'], new SocialRegistrationProof('facebook', $fixture['subject'], null, false, $fixture['issuedAt'] - 1), $fixture['token']],
            [$fixture['context'], $fixture['proof'], EnrollmentToken::fromString(bin2hex(random_bytes(32)))],
        ];
        foreach ($wrong as $attempt) {
            $this->assertThrows(fn () => $store->consume(...$attempt), OAuthDenied::class);
        }

        self::assertSame('person@example.test', $store->consume($fixture['context'], $fixture['proof'], $fixture['token'])->email()->value);
        $this->assertThrows(fn () => $store->consume($fixture['context'], $fixture['proof'], $fixture['token']), OAuthDenied::class);
    }

    public function test_a_new_challenge_replaces_the_previous_token_and_mailbox(): void
    {
        $fixture = $this->fixture();
        $store = $this->store();
        $store->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        $replacement = EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        $claim = MailboxVerification::forIdentity($fixture['claim']->identity(), EmailAddress::fromString('other@example.test'),
            $fixture['issuedAt'], Date::now()->getTimestamp());
        $store->issue($fixture['context'], $claim, $replacement);

        $this->assertThrows(fn () => $store->consume($fixture['context'], $fixture['proof'], $fixture['token']), OAuthDenied::class);
        self::assertSame('other@example.test', $store->consume($fixture['context'], $fixture['proof'], $replacement)->email()->value);
    }

    public function test_verified_mailbox_grant_is_revocable_and_preserves_the_original_ttl(): void
    {
        $fixture = $this->fixture(420);
        $store = $this->store();
        $store->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        $redis = Redis::connection('cache');
        $remaining = $redis->pttl($fixture['key']);

        $grant = $store->consume($fixture['context'], $fixture['proof'], $fixture['token']);
        self::assertSame('person@example.test', $grant->email()->value);
        $reference = $grant->reference();
        self::assertFalse(hash_equals($fixture['token']->reveal(), $reference->reveal()));
        self::assertGreaterThan(0, $redis->pttl($fixture['key']));
        self::assertLessThanOrEqual($remaining, $redis->pttl($fixture['key']));
        self::assertSame('person@example.test',
            $store->mailboxFor($fixture['context'], $fixture['proof'], $reference)?->value);
        self::assertNull($store->mailboxFor($fixture['context'], $fixture['proof'], $fixture['token']));
        self::assertNull($store->mailboxFor(new OAuthContext(bin2hex(random_bytes(20)), null), $fixture['proof'], $reference));
        self::assertFalse(str_contains(print_r($grant, true), $reference->reveal()));
        self::assertSame('{}', json_encode($grant, JSON_THROW_ON_ERROR));

        $store->forget($fixture['context'], $fixture['proof'], $fixture['token']);
        self::assertNotNull($store->mailboxFor($fixture['context'], $fixture['proof'], $reference));
        $store->forget($fixture['context'], $fixture['proof']);
        self::assertNull($store->mailboxFor($fixture['context'], $fixture['proof'], $reference));
        self::assertSame(0, $redis->exists($fixture['key']));
    }

    public function test_conditional_cleanup_cannot_revoke_a_replacement_challenge(): void
    {
        $fixture = $this->fixture();
        $store = $this->store();
        $store->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        $replacement = EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        $store->issue($fixture['context'], $fixture['claim'], $replacement);
        $store->forget($fixture['context'], $fixture['proof'], $fixture['token']);
        $grant = $store->consume($fixture['context'], $fixture['proof'], $replacement);
        self::assertSame('person@example.test', $grant->email()->value);

        $another = EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        $store->issue($fixture['context'], $fixture['claim'], $another);
        self::assertNull($store->mailboxFor($fixture['context'], $fixture['proof'], $grant->reference()));
        $store->forget($fixture['context'], $fixture['proof'], $another);
        $this->assertThrows(fn () => $store->consume($fixture['context'], $fixture['proof'], $another), OAuthDenied::class);
    }

    public function test_grant_cannot_be_serialized_and_expires_even_if_redis_still_has_the_record(): void
    {
        $point = Date::now()->toImmutable();
        Date::setTestNow($point);
        $fixture = $this->fixture();
        $store = $this->store();
        $store->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        $grant = $store->consume($fixture['context'], $fixture['proof'], $fixture['token']);
        $this->assertThrows(fn () => serialize($grant), \LogicException::class);

        Date::setTestNow($point->addSeconds(600));
        self::assertSame(1, Redis::connection('cache')->exists($fixture['key']));
        $this->assertThrows(
            fn () => $store->mailboxFor($fixture['context'], $fixture['proof'], $grant->reference()),
            OAuthDenied::class,
        );
    }

    public function test_expired_or_corrupted_records_are_rejected(): void
    {
        $point = Date::now()->toImmutable();
        Date::setTestNow($point);
        $fixture = $this->fixture();
        $store = $this->store();
        $store->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        Date::setTestNow($point->addSeconds(600));
        $this->assertThrows(fn () => $store->consume($fixture['context'], $fixture['proof'], $fixture['token']), OAuthDenied::class);
        $this->assertThrows(fn () => $store->issue($fixture['context'], $fixture['claim'], $fixture['token']), OAuthDenied::class);

        Date::setTestNow($point);
        Redis::connection('cache')->setex($fixture['key'], 60, 'corrupted-envelope');
        $this->assertThrows(fn () => $store->consume($fixture['context'], $fixture['proof'], $fixture['token']), OAuthDenied::class);
    }

    public function test_encrypted_record_cannot_be_moved_to_a_different_session(): void
    {
        $first = $this->fixture();
        $second = $this->fixture();
        $store = $this->store();
        $store->issue($first['context'], $first['claim'], $first['token']);
        $redis = Redis::connection('cache');
        $redis->setex($second['key'], 30, $redis->get($first['key']));

        $this->assertThrows(fn () => $store->consume($second['context'], $second['proof'], $first['token']), OAuthDenied::class);
        self::assertSame('person@example.test', $store->consume($first['context'], $first['proof'], $first['token'])->email()->value);
    }

    public function test_connection_failure_is_reported_as_unavailable(): void
    {
        $this->app->make('config')->set('database.redis.enrollment_unavailable', [
            'host' => '127.0.0.1', 'port' => 1, 'database' => 0, 'timeout' => 0.2, 'read_timeout' => 0.2,
        ]);
        $store = new RedisEnrollmentChallenges($this->app->make(OAuthClock::class), 'enrollment_unavailable');
        $fixture = $this->fixture();

        $this->assertThrows(fn () => $store->issue($fixture['context'], $fixture['claim'], $fixture['token']), OAuthUnavailable::class);
        $this->assertThrows(fn () => $store->consume($fixture['context'], $fixture['proof'], $fixture['token']), OAuthUnavailable::class);
        $this->assertThrows(fn () => $store->mailboxFor($fixture['context'], $fixture['proof'], $fixture['token']), OAuthUnavailable::class);
        $this->assertThrows(fn () => $store->forget($fixture['context'], $fixture['proof']), OAuthUnavailable::class);
        self::assertSame(0, Redis::connection('cache')->exists($fixture['key']));
    }

    public function test_two_actual_processes_can_redeem_the_same_challenge_only_once(): void
    {
        $fixture = $this->fixture();
        $this->store()->issue($fixture['context'], $fixture['claim'], $fixture['token']);
        $request = json_encode([
            'session' => $fixture['context']->sessionId(),
            'subject' => $fixture['subject'],
            'issued_at' => $fixture['issuedAt'],
            'token' => $fixture['token']->reveal(),
        ], JSON_THROW_ON_ERROR);
        $processes = [];
        try {
            for ($index = 0; $index < 2; $index++) {
                $input = new InputStream();
                $worker = new Process(['php', dirname(__DIR__).'/Support/enrollment-worker.php'], dirname(__DIR__, 2),
                    input: $input, timeout: 20);
                $worker->start();
                $processes[] = [$worker, $input];
            }
            foreach ($processes as [$worker]) {
                while ($worker->isRunning() && !str_contains($worker->getOutput(), "READY\n")) {
                    $worker->checkTimeout();
                    usleep(10000);
                }
                self::assertTrue(str_contains($worker->getOutput(), "READY\n"), 'Worker did not reach the barrier.');
            }
            foreach ($processes as [, $input]) {
                $input->write($request."\n");
                $input->close();
            }
            $results = [];
            foreach ($processes as [$worker]) {
                self::assertSame(0, $worker->wait(), 'Worker did not complete normally.');
                $results[] = trim(str_replace("READY\n", '', $worker->getOutput()));
            }
            sort($results);
            self::assertSame(['ACCEPTED', 'DENIED'], $results);
        } finally {
            foreach ($processes as [$worker]) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    private function store(): EnrollmentChallenges
    {
        return $this->app->make(EnrollmentChallenges::class);
    }

    private function fixture(int $age = 0): array
    {
        $now = Date::now()->getTimestamp();
        $issuedAt = $now - $age;
        $subject = bin2hex(random_bytes(16));
        $context = new OAuthContext(bin2hex(random_bytes(20)), null);
        $proof = new SocialRegistrationProof('facebook', $subject, null, false, $issuedAt);
        $identity = SocialIdentity::fromProvider(SocialProvider::Facebook, $subject, null, false);
        $claim = MailboxVerification::forIdentity($identity, EmailAddress::fromString('Person@Example.test'), $issuedAt, $now);
        $token = EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        $binding = json_encode([base64_encode($context->sessionId()), 'facebook', $subject, $claim->expiresAt], JSON_THROW_ON_ERROR);
        $key = 'identity:enrollment:challenge:'.hash_hmac('sha256', $binding, config('app.key'));
        $this->keys[] = $key;

        return compact('context', 'proof', 'subject', 'issuedAt', 'claim', 'token', 'key');
    }
}
