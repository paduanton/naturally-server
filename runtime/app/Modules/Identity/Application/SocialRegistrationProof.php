<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\MailboxVerification;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Domain\SocialRegistrationWindow;

final readonly class SocialRegistrationProof
{
    public function __construct(
        private string $provider,
        #[\SensitiveParameter] private string $subject,
        #[\SensitiveParameter] private ?string $email,
        private bool $verified,
        private int $issuedAt,
    ) {}

    public function identityAt(int $now): SocialIdentity
    {
        $this->expirationAt($now);
        try {
            $provider = SocialProvider::tryFrom($this->provider) ?? throw new OAuthDenied();

            return SocialIdentity::fromProvider($provider, $this->subject, $this->email, $this->verified);
        } catch (\InvalidArgumentException) {
            throw new OAuthDenied();
        }
    }

    public function verifyMailbox(EmailAddress $email, int $now): MailboxVerification
    {
        return MailboxVerification::forIdentity($this->identityAt($now), $email, $this->issuedAt, $now);
    }

    public function expirationAt(int $now): int
    {
        try {
            return SocialRegistrationWindow::expiration($this->issuedAt, $now);
        } catch (\InvalidArgumentException) {
            throw new OAuthDenied();
        }
    }

    public function __debugInfo(): array
    {
        return ['proof' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Registration proof cannot be serialized.');
    }
}
