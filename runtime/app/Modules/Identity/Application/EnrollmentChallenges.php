<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Modules\Identity\Domain\MailboxVerification;

interface EnrollmentChallenges
{
    public function issue(OAuthContext $context, MailboxVerification $claim, EnrollmentToken $token): void;

    public function consume(OAuthContext $context, SocialRegistrationProof $proof, EnrollmentToken $token): MailboxGrant;

    public function mailboxFor(OAuthContext $context, SocialRegistrationProof $proof, EnrollmentToken $reference): ?EmailAddress;

    public function forget(OAuthContext $context, SocialRegistrationProof $proof, ?EnrollmentToken $expectedToken = null): void;
}
