<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\DisplayName;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\Username;
use App\Modules\Identity\Domain\VerifiedSocialRegistration;

final readonly class RegisterSocialAccount
{
    public function __construct(private OAuthClock $clock, private SocialRegistrationStore $store, private ResolveRegistrationMailbox $mailboxes) {}

    public function handle(#[\SensitiveParameter] SocialRegistrationInput $input, ?OAuthContext $context = null): SocialSignInData
    {
        $registration = VerifiedSocialRegistration::fromIdentity(
            $input->proof->identityAt($this->clock->now()),
            DisplayName::fromString($input->name),
            Username::fromString($input->username),
            EmailAddress::fromString($input->email),
            $this->mailboxes->handle($context, $input->proof),
        );

        return $this->store->register($registration);
    }
}
