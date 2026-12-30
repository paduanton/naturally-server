<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthPending;
use App\Modules\Identity\Application\OAuthStateStore;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\OAuthState;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\RedisOAuthStateStore;
use App\Shared\Infrastructure\RuntimeApplicationFactory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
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
final class OAuthStateTest extends TestCase
{
    /** @var list<string> */
    private array $keys = [];

    public function createApplication(): Application
    {
        $application = RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
        $application->make(Kernel::class)->bootstrap();
        if (!$application->environment('testing')) {
            throw new \RuntimeException('OAuth state tests require the isolated testing environment.');
        }

        return $application;
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->keys as $key) {
                Redis::connection('cache')->del($key);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testStateIsEncryptedBoundToSessionProviderAndActorAndConsumedOnce(): void
    {
        $store = $this->app->make(OAuthStateStore::class);
        $context = $this->context(7);
        [$state, $key] = $this->state();
        $verifier = bin2hex(random_bytes(48));
        $store->remember($context, SocialProvider::Google, OAuthPurpose::Link, $state, $verifier);

        $redis = Redis::connection('cache');
        $record = $redis->hgetall($key);
        $encoded = json_encode($record, JSON_THROW_ON_ERROR);
        foreach ([$state, $context->sessionId(), $verifier] as $secret) {
            self::assertFalse(str_contains($encoded, $secret));
        }
        $ttl = $redis->ttl($key);
        self::assertGreaterThan(0, $ttl);
        self::assertLessThanOrEqual(600, $ttl);
        self::assertSame($key, json_decode(Crypt::decryptString($record['payload']), true, flags: JSON_THROW_ON_ERROR)['state_key']);

        $mismatches = [
            [$this->context(7), SocialProvider::Google],
            [new OAuthContext($context->sessionId(), 8), SocialProvider::Google],
            [$context, SocialProvider::X],
        ];
        foreach ($mismatches as [$wrong, $provider]) {
            $this->assertThrows(fn () => $store->consume($wrong, $provider, $state), OAuthDenied::class);
        }

        $pending = $store->consume($context, SocialProvider::Google, $state);
        self::assertSame(OAuthPurpose::Link, $pending->purpose);
        self::assertSame(7, $pending->actorId);
        self::assertTrue(hash_equals($verifier, $pending->verifier() ?? ''));
        $this->assertThrows(fn () => $store->consume($context, SocialProvider::Google, $state), OAuthDenied::class);
    }

    public function testDuplicateStateCannotOverwriteAnExistingProof(): void
    {
        $store = $this->app->make(OAuthStateStore::class);
        $context = $this->context(7);
        [$state] = $this->state();
        $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Link, $state, null);

        $this->assertThrows(
            fn () => $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Confirm, $state, null),
            OAuthDenied::class,
        );
        $pending = $store->consume($context, SocialProvider::Facebook, $state);
        self::assertSame(OAuthPurpose::Link, $pending->purpose);
        self::assertNull($pending->verifier());
    }

    public function testExpiredFutureAndCorruptedProofsAreRejected(): void
    {
        $store = $this->app->make(OAuthStateStore::class);
        $context = $this->context();
        $issued = Date::now()->toImmutable();

        foreach ([600, -1] as $offset) {
            [$state] = $this->state();
            Date::setTestNow($issued);
            try {
                $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Login, $state, null);
                Date::setTestNow($issued->addSeconds($offset));
                $this->assertThrows(fn () => $store->consume($context, SocialProvider::Facebook, $state), OAuthDenied::class);
            } finally {
                Date::setTestNow();
            }
        }

        foreach (['corrupted', Crypt::encryptString('not JSON')] as $payload) {
            [$state, $key] = $this->state();
            $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Login, $state, null);
            Redis::connection('cache')->hset($key, 'payload', $payload);
            $this->assertThrows(fn () => $store->consume($context, SocialProvider::Facebook, $state), OAuthDenied::class);
        }
    }

    public function testEncryptedRecordMustBelongToTheSpecificState(): void
    {
        $store = $this->app->make(OAuthStateStore::class);
        $context = $this->context();
        [$first, $firstKey] = $this->state();
        [$second, $secondKey] = $this->state();
        $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Login, $first, null);
        $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Login, $second, null);

        $redis = Redis::connection('cache');
        $redis->hset($firstKey, 'payload', $redis->hget($secondKey, 'payload'));
        $this->assertThrows(fn () => $store->consume($context, SocialProvider::Facebook, $first), OAuthDenied::class);
        self::assertSame(OAuthPurpose::Login, $store->consume($context, SocialProvider::Facebook, $second)->purpose);
    }

    public function testInvalidPurposeOrMissingPkceNeverCreatesProof(): void
    {
        $store = $this->app->make(OAuthStateStore::class);
        $cases = [
            [$this->context(), SocialProvider::Facebook, OAuthPurpose::Link, null],
            [$this->context(7), SocialProvider::Facebook, OAuthPurpose::Login, null],
            [$this->context(), SocialProvider::Google, OAuthPurpose::Login, null],
            [$this->context(), SocialProvider::X, OAuthPurpose::Login, 'short'],
            [$this->context(), SocialProvider::Facebook, OAuthPurpose::Login, 'short'],
        ];
        foreach ($cases as [$context, $provider, $purpose, $verifier]) {
            [$state, $key] = $this->state();
            $this->assertThrows(
                fn () => $store->remember($context, $provider, $purpose, $state, $verifier),
                \InvalidArgumentException::class,
            );
            self::assertSame(0, (int) Redis::connection('cache')->exists($key));
        }

        $this->assertThrows(
            fn () => $store->remember($this->context(), SocialProvider::Facebook, OAuthPurpose::Login, 'invalid', null),
            \InvalidArgumentException::class,
        );
    }

    public function testUnavailableRedisFailsClosedOnReadAndWrite(): void
    {
        config(['database.redis.outage' => [
            'host' => 'redis', 'port' => 1, 'database' => 1, 'timeout' => 0.2, 'read_timeout' => 0.2,
        ]]);
        $store = new RedisOAuthStateStore('outage');
        $context = $this->context();
        [$state] = $this->state();

        $this->assertThrows(
            fn () => $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Login, $state, null),
            OAuthUnavailable::class,
        );
        $this->assertThrows(fn () => $store->consume($context, SocialProvider::Facebook, $state), OAuthUnavailable::class);
    }

    public function testConcurrentConsumersReceiveExactlyOneProof(): void
    {
        $store = $this->app->make(OAuthStateStore::class);
        $context = $this->context();
        [$state] = $this->state();
        $store->remember($context, SocialProvider::Facebook, OAuthPurpose::Login, $state, null);
        $payload = json_encode(['session' => $context->sessionId(), 'state' => $state], JSON_THROW_ON_ERROR);
        $workers = [];

        try {
            for ($i = 0; $i < 2; $i++) {
                $input = new InputStream();
                $input->write($payload."\n");
                $worker = new Process([PHP_BINARY, dirname(__DIR__).'/Support/oauth-state-worker.php'],
                    dirname(__DIR__, 2), input: $input, timeout: 20);
                $workers[] = [$worker, $input];
                $worker->start();
            }
            foreach ($workers as [$worker]) {
                while (!str_starts_with($worker->getOutput(), "READY\n") && $worker->isRunning()) {
                    $worker->checkTimeout();
                    usleep(10000);
                }
                self::assertTrue(str_starts_with($worker->getOutput(), "READY\n"), 'OAuth consumer missed the test barrier.');
            }
            foreach ($workers as [$worker, $input]) {
                $input->write("GO\n");
                $input->close();
            }
            $outcomes = [];
            foreach ($workers as [$worker]) {
                $worker->wait();
                self::assertTrue($worker->isSuccessful(), 'OAuth consumer failed.');
                $outcomes[] = trim($worker->getOutput());
            }
            sort($outcomes);
            self::assertSame(["READY\nACCEPTED", "READY\nREJECTED"], $outcomes);
        } finally {
            foreach ($workers as [$worker, $input]) {
                $input->close();
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    public function testSensitiveProofObjectsRedactTheirSecrets(): void
    {
        [$state] = $this->state();
        $context = $this->context();
        $verifier = bin2hex(random_bytes(48));
        $objects = [new OAuthState($state), $context, new OAuthPending(OAuthPurpose::Login, null, $verifier)];

        foreach ($objects as $object) {
            ob_start();
            try {
                var_dump($object);
                $debug = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $encoded = json_encode($object, JSON_THROW_ON_ERROR);
            foreach ([$state, $context->sessionId(), $verifier] as $secret) {
                self::assertFalse(str_contains($debug, $secret));
                self::assertFalse(str_contains($encoded, $secret));
            }
            $this->assertThrows(fn () => serialize($object), \LogicException::class);
        }

        foreach ([['', null], [str_repeat('a', 256), null], [$context->sessionId(), 0]] as [$id, $actor]) {
            $this->assertThrows(fn () => new OAuthContext($id, $actor), \InvalidArgumentException::class);
        }
    }

    private function context(?int $actor = null): OAuthContext
    {
        return new OAuthContext(bin2hex(random_bytes(20)), $actor);
    }

    /** @return array{string, string} */
    private function state(): array
    {
        $state = bin2hex(random_bytes(24));
        $key = 'identity:oauth:'.hash_hmac('sha256', $state, config('app.key'));
        $this->keys[] = $key;

        return [$state, $key];
    }
}
