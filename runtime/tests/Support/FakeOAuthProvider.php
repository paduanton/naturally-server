<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Application\OAuthAuthorization;
use App\Modules\Identity\Application\OAuthCallbackProof;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use Closure;

final class FakeOAuthProvider implements OAuthProvider
{
    public int $exchanges = 0;
    public bool $unavailable = false;
    public ?SocialIdentity $identity = null;
    public ?Closure $duringExchange = null;
    public ?bool $exchangedUsingIssuedVerifier = null;

    /** @var list<OAuthAuthorization> */
    public array $authorizations = [];

    public function begin(SocialProvider $provider): OAuthAuthorization
    {
        if ($this->unavailable) {
            throw new OAuthUnavailable();
        }

        $state = bin2hex(random_bytes(24));
        $authorization = new OAuthAuthorization('https://provider.example.test/authorize?state='.$state, $state,
            $provider === SocialProvider::Facebook ? null : bin2hex(random_bytes(48)));
        $this->authorizations[] = $authorization;

        return $authorization;
    }

    public function identify(SocialProvider $provider, OAuthCallbackProof $proof): SocialIdentity
    {
        $this->exchanges++;
        foreach ($this->authorizations as $authorization) {
            if (hash_equals($authorization->state(), $proof->state())) {
                $this->exchangedUsingIssuedVerifier = $authorization->verifier() === $proof->verifier();
                break;
            }
        }
        if ($this->duringExchange !== null) {
            ($this->duringExchange)();
        }
        if ($this->unavailable || $this->identity === null) {
            throw new OAuthUnavailable();
        }

        return $this->identity;
    }
}
