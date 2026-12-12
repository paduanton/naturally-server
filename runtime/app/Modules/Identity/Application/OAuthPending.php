<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;

final readonly class OAuthPending
{
    public function __construct(
        public OAuthPurpose $purpose,
        public ?int $actorId,
        #[\SensitiveParameter] private ?string $verifier,
    ) {}

    public function verifier(): ?string
    {
        return $this->verifier;
    }

    public function __debugInfo(): array
    {
        return ['pending' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('OAuth proofs cannot be serialized.');
    }
}
