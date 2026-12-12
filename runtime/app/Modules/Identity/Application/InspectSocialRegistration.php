<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class InspectSocialRegistration
{
    public function __construct(private OAuthClock $clock, private ResolveRegistrationMailbox $mailboxes) {}

    public function handle(#[\SensitiveParameter] SocialRegistrationProof $proof, ?OAuthContext $context = null): SocialRegistrationData
    {
        $identity = $proof->identityAt($this->clock->now());

        $mailbox = $this->mailboxes->handle($context, $proof);
        return new SocialRegistrationData($identity->provider->value, ($mailbox ?? $identity->email())?->value,
            $mailbox !== null || $identity->emailVerified);
    }
}
