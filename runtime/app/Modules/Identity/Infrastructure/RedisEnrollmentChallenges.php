<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\MailboxGrant;
use App\Modules\Identity\Application\OAuthClock;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Modules\Identity\Domain\MailboxVerification;
use App\Modules\Identity\Domain\SocialIdentity;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Redis;

final readonly class RedisEnrollmentChallenges implements EnrollmentChallenges
{
    private const string GRANT = <<<'LUA'
        if redis.call('GET', KEYS[1]) ~= ARGV[1] or redis.call('PTTL', KEYS[1]) <= 0 then return 0 end
        return redis.call('SET', KEYS[1], ARGV[2], 'KEEPTTL') and 1 or 0
        LUA;

    private const string FORGET = <<<'LUA'
        if redis.call('GET', KEYS[1]) ~= ARGV[1] then return 0 end
        return redis.call('DEL', KEYS[1])
        LUA;

    public function __construct(private OAuthClock $clock, private string $connection = 'cache') {}

    public function issue(
        #[\SensitiveParameter] OAuthContext $context,
        #[\SensitiveParameter] MailboxVerification $claim,
        #[\SensitiveParameter] EnrollmentToken $token,
    ): void {
        $key = $this->key($context, $claim->identity(), $claim->expiresAt);
        $payload = $this->encrypt($key, 'pending', $token, $claim->email());
        try {
            $remaining = $claim->secondsRemaining($this->clock->now());
        } catch (\InvalidArgumentException) {
            throw new OAuthDenied();
        }

        try {
            $stored = Redis::connection($this->connection)->setex($key, $remaining, $payload);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
        if ($stored !== true && $stored !== 'OK') {
            throw new OAuthUnavailable();
        }
    }

    public function consume(
        #[\SensitiveParameter] OAuthContext $context,
        #[\SensitiveParameter] SocialRegistrationProof $proof,
        #[\SensitiveParameter] EnrollmentToken $token,
    ): MailboxGrant {
        [$key, $expiresAt] = $this->pendingKey($context, $proof);
        $payload = $this->read($key);
        if ($payload === null) {
            throw new OAuthDenied();
        }

        $email = $this->mailbox($key, $payload, 'pending', $token);
        $reference = EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        $grant = $this->encrypt($key, 'granted', $reference, $email);
        try {
            $granted = Redis::connection($this->connection)->eval(self::GRANT, 1, $key, $payload, $grant);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
        if ((int) $granted !== 1 || $this->clock->now() >= $expiresAt) {
            throw new OAuthDenied();
        }

        return new MailboxGrant($email, $reference);
    }

    public function mailboxFor(
        #[\SensitiveParameter] OAuthContext $context,
        #[\SensitiveParameter] SocialRegistrationProof $proof,
        #[\SensitiveParameter] EnrollmentToken $reference,
    ): ?EmailAddress {
        [$key, $expiresAt] = $this->pendingKey($context, $proof);
        $payload = $this->read($key);
        if ($payload === null || $this->clock->now() >= $expiresAt) {
            return null;
        }
        try {
            return $this->mailbox($key, $payload, 'granted', $reference);
        } catch (OAuthDenied) {
            return null;
        }
    }

    public function forget(
        #[\SensitiveParameter] OAuthContext $context,
        #[\SensitiveParameter] SocialRegistrationProof $proof,
        #[\SensitiveParameter] ?EnrollmentToken $expectedToken = null,
    ): void {
        [$key] = $this->pendingKey($context, $proof);
        try {
            $redis = Redis::connection($this->connection);
            if ($expectedToken === null) {
                $redis->del($key);
                return;
            }
            $payload = $this->read($key);
            if ($payload !== null) {
                $this->mailbox($key, $payload, 'pending', $expectedToken);
                $redis->eval(self::FORGET, 1, $key, $payload);
            }
        } catch (OAuthDenied) {
            return;
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
    }

    /** @return array{string, int} */
    private function pendingKey(OAuthContext $context, SocialRegistrationProof $proof): array
    {
        $now = $this->clock->now();
        $expiresAt = $proof->expirationAt($now);

        return [$this->key($context, $proof->identityAt($now), $expiresAt), $expiresAt];
    }

    private function read(string $key): ?string
    {
        try {
            $payload = Redis::connection($this->connection)->get($key);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }

        return is_string($payload) && $payload !== '' ? $payload : null;
    }

    private function encrypt(
        string $key,
        string $state,
        #[\SensitiveParameter] EnrollmentToken $token,
        #[\SensitiveParameter] EmailAddress $email,
    ): string {
        return Crypt::encryptString(json_encode([
            'key' => $key,
            'state' => $state,
            'token_digest' => $this->digest($state, $token),
            'email' => $email->value,
        ], JSON_THROW_ON_ERROR));
    }

    private function mailbox(
        string $key,
        #[\SensitiveParameter] string $payload,
        string $state,
        #[\SensitiveParameter] EnrollmentToken $token,
    ): EmailAddress {
        try {
            $data = json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($data) || count($data) !== 4 || ($data['key'] ?? null) !== $key || ($data['state'] ?? null) !== $state
                || !is_string($data['token_digest'] ?? null) || !hash_equals($this->digest($state, $token), $data['token_digest'])
                || !is_string($data['email'] ?? null)) {
                throw new OAuthDenied();
            }

            return EmailAddress::fromString($data['email']);
        } catch (DecryptException|\JsonException|\InvalidArgumentException) {
            throw new OAuthDenied();
        }
    }

    private function key(
        #[\SensitiveParameter] OAuthContext $context,
        #[\SensitiveParameter] SocialIdentity $identity,
        int $expiresAt,
    ): string {
        if ($context->actorId !== null) {
            throw new OAuthDenied();
        }
        $binding = json_encode([
            base64_encode($context->sessionId()), $identity->provider->value, $identity->subject(), $expiresAt,
        ], JSON_THROW_ON_ERROR);

        return 'identity:enrollment:challenge:'.hash_hmac('sha256', $binding, config('app.key'));
    }

    private function digest(string $state, #[\SensitiveParameter] EnrollmentToken $token): string
    {
        return hash_hmac('sha256', 'identity:enrollment:'.$state.':'.$token->reveal(), config('app.key'));
    }
}
