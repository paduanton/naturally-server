<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class OAuthContext
{
    public function __construct(
        #[\SensitiveParameter] private string $sessionId,
        public ?int $actorId,
        public ?int $confirmedAt = null,
        #[\SensitiveParameter] private ?string $guestBinding = null,
    ) {
        if ($sessionId === '' || strlen($sessionId) > 255 || ($actorId !== null && $actorId < 1)) {
            throw new \InvalidArgumentException('Invalid OAuth context.');
        }
    }

    public function sessionId(): string
    {
        return $this->sessionId;
    }

    public function guestBinding(): ?string
    {
        return $this->guestBinding;
    }

    public function __debugInfo(): array
    {
        return ['context' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('OAuth context cannot be serialized.');
    }
}
