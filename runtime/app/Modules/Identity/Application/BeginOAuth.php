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

    public function handle(OAuthContext $context, SocialProvider|string $provider, OAuthPurpose|string $purpose): OAuthAuthorization
    {
        $provider = is_string($provider) ? SocialProvider::tryFrom($provider) : $provider;
        $purpose = is_string($purpose) ? OAuthPurpose::tryFrom($purpose) : $purpose;
        if ($provider === null || $purpose === null) {
            throw new OAuthDenied();
        }
        $this->policy->authorize($context, $purpose);
        $authorization = $this->provider->begin($provider);
        $this->states->remember($context, $provider, $purpose, $authorization->state(), $authorization->verifier());

        return $authorization;
    }
}
