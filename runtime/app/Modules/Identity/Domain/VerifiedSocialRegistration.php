<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final readonly class VerifiedSocialRegistration
{
    private function __construct(
        public SocialIdentity $identity,
        public DisplayName $name,
        public Username $username,
        public EmailAddress $email,
    ) {}

    public static function fromIdentity(
        #[\SensitiveParameter] SocialIdentity $identity,
        DisplayName $name,
        Username $username,
        #[\SensitiveParameter] EmailAddress $email,
        #[\SensitiveParameter] ?EmailAddress $mailbox = null,
    ): self {
        $verified = $mailbox ?? ($identity->emailVerified ? $identity->email() : null);
        if ($verified?->value !== $email->value) {
            throw new \DomainException('Email ownership must be verified before social registration.');
        }

        return new self($identity, $name, $username, $email);
    }

    public function __debugInfo(): array
    {
        return ['registration' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Registration identity cannot be serialized.');
    }
}
