<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final readonly class OAuthState
{
    public function __construct(#[\SensitiveParameter] private string $value)
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{32,128}\z/D', $value)) {
            throw new \InvalidArgumentException('Invalid OAuth state.');
        }
    }

    public function reveal(): string
    {
        return $this->value;
    }

    public function __debugInfo(): array
    {
        return ['state' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('OAuth state cannot be serialized.');
    }
}
