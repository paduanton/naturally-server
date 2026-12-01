<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\SocialProvider;

final readonly class BeginOAuth
{
    public function __construct(
        private OAuthProvider $provider,
        private OAuthStateStore $states,
        private OAuthFlowPolicy $policy,
    ) {}

    public function handle(OAuthContext $context, SocialProvider $provider, OAuthPurpose $purpose): OAuthAuthorization
    {
        $this->policy->authorize($context, $purpose);
        $authorization = $this->provider->begin($provider);
        $this->states->remember($context, $provider, $purpose, $authorization->state(), $authorization->verifier());

        return $authorization;
    }
}
