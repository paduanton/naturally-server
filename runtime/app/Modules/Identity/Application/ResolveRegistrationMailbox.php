<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EmailAddress;

final readonly class ResolveRegistrationMailbox
{
    public function __construct(private EnrollmentChallenges $challenges) {}

    public function handle(?OAuthContext $context, #[\SensitiveParameter] SocialRegistrationProof $proof): ?EmailAddress
    {
        if ($proof->mailboxGrant === null) {
            return null;
        }

        return $this->challenges->mailboxFor($context ?? throw new OAuthDenied(), $proof, $proof->mailboxGrant);
    }
}
