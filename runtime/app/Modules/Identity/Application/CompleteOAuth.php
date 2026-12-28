<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\SocialIdentityConflict;
use App\Modules\Identity\Domain\SocialProvider;

final readonly class CompleteOAuth
{
    public function __construct(
        private OAuthStateStore $states,
        private OAuthProvider $provider,
        private OAuthFlowPolicy $policy,
        private SocialAuthenticationStore $accounts,
        private LinkSocialAccount $links,
        private RestoreSocialAccount $restoration,
    ) {}

    public function handle(
        OAuthContext $context,
        SocialProvider|string $provider,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] ?string $code,
        ?string $providerError = null,
    ): OAuthResult {
        $provider = is_string($provider) ? SocialProvider::tryFrom($provider) : $provider;
        if ($provider === null) {
            throw new OAuthDenied();
        }
        $pending = $this->states->consume($context, $provider, $state);
        if ($code === null) {
            throw match ($providerError) {
                'access_denied' => new OAuthCallbackRejected($pending->purpose, 'cancelled'),
                'temporarily_unavailable', 'server_error' => new OAuthCallbackRejected($pending->purpose, 'unavailable'),
                default => new OAuthDenied(),
            };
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

        if ($pending->purpose === OAuthPurpose::Restore) {
            $restored = $this->restoration->handle($identity);

            return new OAuthResult(OAuthPurpose::Restore, $restored->actorId, $restored->methodId);
        }
        if ($actor === null) {
            $match = $this->accounts->actorForIdentity($identity);

            return $match === null
                ? new OAuthResult(OAuthPurpose::Login, registrationIdentity: $identity)
                : new OAuthResult(OAuthPurpose::Login, $match->actorId, $match->methodId);
        }

        if ($pending->purpose === OAuthPurpose::Link) {
            $this->policy->assertRecentConfirmation($context->confirmedAt);
            try {
                $method = $this->links->handle($actor, $identity)->id;
            } catch (SocialIdentityConflict) {
                throw new OAuthLinkConflict();
            }
        } else {
            $method = $this->accounts->confirm($actor, $identity);
        }

        return new OAuthResult($pending->purpose, $actor->actorId, $method);
    }
}
