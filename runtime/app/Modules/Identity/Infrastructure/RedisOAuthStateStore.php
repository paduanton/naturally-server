<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthPending;
use App\Modules\Identity\Application\OAuthStateStore;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\OAuthState;
use App\Modules\Identity\Domain\SocialProvider;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Redis;

final readonly class RedisOAuthStateStore implements OAuthStateStore
{
    private const int TTL_SECONDS = 600;

    private const string REMEMBER = <<<'LUA'
        if redis.call('EXISTS', KEYS[1]) == 1 then return 0 end
        redis.call('HSET', KEYS[1], 'binding', ARGV[1], 'payload', ARGV[2])
        redis.call('EXPIRE', KEYS[1], ARGV[3])
        return 1
        LUA;

    private const string CONSUME = <<<'LUA'
        if redis.call('HGET', KEYS[1], 'binding') ~= ARGV[1] then return nil end
        local payload = redis.call('HGET', KEYS[1], 'payload')
        redis.call('DEL', KEYS[1])
        return payload
        LUA;

    public function __construct(private string $connection = 'cache') {}

    public function remember(
        OAuthContext $context,
        SocialProvider $provider,
        OAuthPurpose $purpose,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] ?string $verifier,
    ): void {
        $key = $this->key(new OAuthState($state));
        if (!$this->validProof($context, $provider, $purpose, $verifier)) {
            throw new \InvalidArgumentException('Invalid OAuth proof.');
        }

        $binding = $this->binding($context, $provider);
        $payload = Crypt::encryptString(json_encode([
            'state_key' => $key,
            'binding' => $binding,
            'purpose' => $purpose->value,
            'actor_id' => $context->actorId,
            'verifier' => $verifier,
            'issued_at' => Date::now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR));

        try {
            $stored = Redis::connection($this->connection)
                ->eval(self::REMEMBER, 1, $key, $binding, $payload, (string) self::TTL_SECONDS);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
        if ((int) $stored !== 1) {
            throw new OAuthDenied();
        }
    }

    public function consume(
        OAuthContext $context,
        SocialProvider $provider,
        #[\SensitiveParameter] string $state,
    ): OAuthPending {
        $key = $this->key(new OAuthState($state));
        $binding = $this->binding($context, $provider);
        try {
            $payload = Redis::connection($this->connection)->eval(self::CONSUME, 1, $key, $binding);
        } catch (\RedisException) {
            throw new OAuthUnavailable();
        }
        if (!is_string($payload) || $payload === '') {
            throw new OAuthDenied();
        }

        try {
            $data = json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new OAuthDenied();
        }

        if (!is_array($data) || count($data) !== 6
            || ($data['state_key'] ?? null) !== $key || ($data['binding'] ?? null) !== $binding
            || !array_key_exists('actor_id', $data) || $data['actor_id'] !== $context->actorId
            || !is_string($data['purpose'] ?? null) || !is_int($data['issued_at'] ?? null)
            || !array_key_exists('verifier', $data) || ($data['verifier'] !== null && !is_string($data['verifier']))) {
            throw new OAuthDenied();
        }

        $purpose = OAuthPurpose::tryFrom($data['purpose']);
        $age = Date::now()->getTimestamp() - $data['issued_at'];
        if ($purpose === null || $age < 0 || $age >= self::TTL_SECONDS
            || !$this->validProof($context, $provider, $purpose, $data['verifier'])) {
            throw new OAuthDenied();
        }

        return new OAuthPending($purpose, $context->actorId, $data['verifier']);
    }

    private function validProof(
        OAuthContext $context,
        SocialProvider $provider,
        OAuthPurpose $purpose,
        #[\SensitiveParameter] ?string $verifier,
    ): bool {
        if (in_array($purpose, [OAuthPurpose::Login, OAuthPurpose::Restore], true) !== ($context->actorId === null)) {
            return false;
        }

        return $verifier === null
            ? $provider === SocialProvider::Facebook
            : preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/D', $verifier) === 1;
    }

    private function key(OAuthState $state): string
    {
        return 'identity:oauth:'.hash_hmac('sha256', $state->reveal(), config('app.key'));
    }

    private function binding(OAuthContext $context, SocialProvider $provider): string
    {
        $identity = $provider->value.'|'.$context->sessionId().'|'.($context->actorId ?? 'guest');
        if ($context->actorId === null && $context->guestBinding() !== null) {
            $identity .= '|'.$context->guestBinding();
        }

        return hash_hmac('sha256', 'identity:oauth:binding:'.$identity, config('app.key'));
    }
}
