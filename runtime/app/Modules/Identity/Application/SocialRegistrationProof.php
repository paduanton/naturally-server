<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;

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
        if ($this->issuedAt > $now || $this->issuedAt <= $now - 600) {
            throw new OAuthDenied();
        }
        $provider = SocialProvider::tryFrom($this->provider) ?? throw new OAuthDenied();

        try {
            return SocialIdentity::fromProvider($provider, $this->subject, $this->email, $this->verified);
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
