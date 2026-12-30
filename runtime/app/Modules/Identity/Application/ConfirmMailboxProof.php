<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EnrollmentToken;

final readonly class ConfirmMailboxProof
{
    public function __construct(private EnrollmentChallenges $challenges) {}

    public function handle(OAuthContext $context, SocialRegistrationProof $proof, #[\SensitiveParameter] string $token): MailboxGrant
    {
        return $this->challenges->consume($context, $proof, EnrollmentToken::fromString($token));
    }
}
