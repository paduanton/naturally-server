<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\SocialIdentity;

final readonly class OAuthResult
{
    public function __construct(
        public OAuthPurpose $purpose,
        public ?int $actorId = null,
        public ?int $methodId = null,
        #[\SensitiveParameter] private ?SocialIdentity $registrationIdentity = null,
    ) {}

    public function registrationIdentity(): ?SocialIdentity
    {
        return $this->registrationIdentity;
    }

    public function __debugInfo(): array
    {
        return ['result' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('OAuth results cannot be serialized.');
    }
}
