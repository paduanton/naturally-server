<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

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
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Redis;

final readonly class RedisEnrollmentChallenges implements EnrollmentChallenges
{
    private const string CONSUME = <<<'LUA'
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
        $payload = Crypt::encryptString(json_encode([
            'key' => $key,
            'token_digest' => $this->digest($token),
            'email' => $claim->email()->value,
        ], JSON_THROW_ON_ERROR));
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
    ): EmailAddress {
        $now = $this->clock->now();
        $expiresAt = $proof->expirationAt($now);
        $key = $this->key($context, $proof->identityAt($now), $expiresAt);
        try {
            $redis = Redis::connection($this->connection);
            $payload = $redis->get($key);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
        if (!is_string($payload) || $payload === '') {
            throw new OAuthDenied();
        }

        $email = $this->mailbox($key, $payload, $token);
        try {
            $removed = $redis->eval(self::CONSUME, 1, $key, $payload);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
        if ((int) $removed !== 1 || $this->clock->now() >= $expiresAt) {
            throw new OAuthDenied();
        }

        return $email;
    }

    private function mailbox(
        string $key,
        #[\SensitiveParameter] string $payload,
        #[\SensitiveParameter] EnrollmentToken $token,
    ): EmailAddress {
        try {
            $data = json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($data) || count($data) !== 3 || ($data['key'] ?? null) !== $key
                || !is_string($data['token_digest'] ?? null) || !hash_equals($this->digest($token), $data['token_digest'])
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

    private function digest(#[\SensitiveParameter] EnrollmentToken $token): string
    {
        return hash_hmac('sha256', 'identity:enrollment:token:'.$token->reveal(), config('app.key'));
    }
}
