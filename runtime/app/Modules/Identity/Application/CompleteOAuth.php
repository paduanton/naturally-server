<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\SocialProvider;

final readonly class CompleteOAuth
{
    public function __construct(
        private OAuthStateStore $states,
        private OAuthProvider $provider,
        private OAuthFlowPolicy $policy,
        private SocialAuthenticationStore $accounts,
        private LinkSocialAccount $links,
    ) {}

    public function handle(
        OAuthContext $context,
        SocialProvider $provider,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] ?string $code,
    ): OAuthResult {
        $pending = $this->states->consume($context, $provider, $state);
        if ($code === null) {
            throw new OAuthDenied();
        }

        $actor = $this->policy->authorize($context, $pending->purpose);
        try {
            $proof = new OAuthCallbackProof($code, $state, $pending->verifier());
        } catch (\InvalidArgumentException) {
            throw new OAuthDenied();
        }
        $identity = $this->provider->identify($provider, $proof);
        if ($identity->provider !== $provider) {
            throw new OAuthDenied();
        }

        if ($actor === null) {
            $match = $this->accounts->actorForIdentity($identity);

            return $match === null
                ? new OAuthResult(OAuthPurpose::Login, registrationIdentity: $identity)
                : new OAuthResult(OAuthPurpose::Login, $match->actorId, $match->methodId);
        }

        if ($pending->purpose === OAuthPurpose::Link) {
            $this->policy->assertRecentConfirmation($context->confirmedAt);
            $method = $this->links->handle($actor, $identity)->id;
        } else {
            $method = $this->accounts->confirm($actor, $identity);
        }

        return new OAuthResult($pending->purpose, $actor->actorId, $method);
    }
}
