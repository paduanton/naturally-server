<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;

final readonly class RequestMailboxProof
{
    public function __construct(
        private EnrollmentChallenges $challenges,
        private MailboxVerificationDelivery $delivery,
        private OAuthClock $clock,
    ) {}

    public function handle(OAuthContext $context, SocialRegistrationProof $proof, #[\SensitiveParameter] string $email): void
    {
        $address = EmailAddress::fromString($email);
        $token = EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        $this->challenges->issue($context, $proof->verifyMailbox($address, $this->clock->now()), $token);

        if (!$this->delivery->send($address, $token)) {
            $this->challenges->forget($context, $proof, $token);
        }
    }
}
