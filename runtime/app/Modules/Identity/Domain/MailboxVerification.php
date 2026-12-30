<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final readonly class MailboxVerification
{
    private function __construct(
        #[\SensitiveParameter] private SocialIdentity $identity,
        #[\SensitiveParameter] private EmailAddress $email,
        public int $expiresAt,
        private int $issuedAt,
    ) {}

    public static function forIdentity(
        #[\SensitiveParameter] SocialIdentity $identity,
        #[\SensitiveParameter] EmailAddress $email,
        int $issuedAt,
        int $now,
    ): self {
        return new self($identity, $email, SocialRegistrationWindow::expiration($issuedAt, $now), $issuedAt);
    }

    public function identity(): SocialIdentity
    {
        return $this->identity;
    }

    public function email(): EmailAddress
    {
        return $this->email;
    }

    public function secondsRemaining(int $now): int
    {
        return SocialRegistrationWindow::expiration($this->issuedAt, $now) - $now;
    }

    public function __debugInfo(): array
    {
        return ['verification' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Mailbox challenges cannot be serialized.');
    }
}
