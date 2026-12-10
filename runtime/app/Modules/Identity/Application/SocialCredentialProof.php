<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class SocialCredentialProof
{
    public function __construct(public SessionActor $actor, public int $methodId, public ?int $confirmedAt) {}

    public function __debugInfo(): array
    {
        return ['proof' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Credential proof cannot be serialized.');
    }
}
