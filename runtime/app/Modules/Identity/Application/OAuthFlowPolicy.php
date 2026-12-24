<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;

final readonly class OAuthFlowPolicy
{
    public function __construct(
        private SocialAuthenticationStore $accounts,
        private OAuthClock $clock,
        private int $confirmationLifetime,
    ) {}

    public function authorize(OAuthContext $context, OAuthPurpose $purpose): ?SessionActor
    {
        if (in_array($purpose, [OAuthPurpose::Login, OAuthPurpose::Restore], true) !== ($context->actorId === null)) {
            throw new OAuthDenied();
        }
        if ($context->actorId === null) {
            return null;
        }

        $actor = new SessionActor($context->actorId, $context->sessionId());
        $this->accounts->assertActive($actor);
        if ($purpose === OAuthPurpose::Link) {
            $this->assertRecentConfirmation($context->confirmedAt);
        }

        return $actor;
    }

    public function assertRecentConfirmation(?int $confirmedAt): void
    {
        $now = $this->clock->now();
        if ($confirmedAt === null || $confirmedAt > $now || $confirmedAt <= $now - $this->confirmationLifetime) {
            throw new OAuthConfirmationRequired();
        }
    }
}
