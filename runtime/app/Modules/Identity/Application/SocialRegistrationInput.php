<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class SocialRegistrationInput
{
    public function __construct(
        public string $name,
        public string $username,
        #[\SensitiveParameter] public string $email,
        #[\SensitiveParameter] public SocialRegistrationProof $proof,
    ) {}

    public function __debugInfo(): array
    {
        return ['input' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Registration input cannot be serialized.');
    }
}
