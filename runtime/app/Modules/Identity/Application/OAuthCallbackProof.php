<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthState;

final readonly class OAuthCallbackProof
{
    public function __construct(
        #[\SensitiveParameter] private string $code,
        #[\SensitiveParameter] private string $state,
        #[\SensitiveParameter] private ?string $verifier,
    ) {
        new OAuthState($state);
        if ($code === '' || strlen($code) > 4096 || preg_match('/[\x00-\x20\x7F]/', $code) === 1
            || ($verifier !== null && preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $verifier) !== 1)) {
            throw new \InvalidArgumentException('Invalid OAuth callback.');
        }
    }

    public function code(): string
    {
        return $this->code;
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
        return ['proof' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('OAuth proof cannot be serialized.');
    }
}
