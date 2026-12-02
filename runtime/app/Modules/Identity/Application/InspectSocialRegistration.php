<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class InspectSocialRegistration
{
    public function __construct(private OAuthClock $clock) {}

    public function handle(#[\SensitiveParameter] SocialRegistrationProof $proof): SocialRegistrationData
    {
        $identity = $proof->identityAt($this->clock->now());

        return new SocialRegistrationData($identity->provider->value, $identity->email()?->value, $identity->emailVerified);
    }
}
