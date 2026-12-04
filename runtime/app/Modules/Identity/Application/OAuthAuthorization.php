<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class OAuthAuthorization
{
    public function __construct(
        #[\SensitiveParameter] private string $url,
        #[\SensitiveParameter] private string $state,
        #[\SensitiveParameter] private ?string $verifier,
    ) {}

    public function url(): string
    {
        return $this->url;
    }

    public function state(): string
    {
        return $this->state;
    }

    public function verifier(): ?string
    {
        return $this->verifier;
    }

    public function __debugInfo(): array
    {
        return ['authorization' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('OAuth authorization cannot be serialized.');
    }
}
