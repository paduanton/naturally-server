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

    public function isLogin(): bool
    {
        return in_array($this->purpose, [OAuthPurpose::Login, OAuthPurpose::Restore], true);
    }

    public function isConfirmation(): bool
    {
        return $this->purpose === OAuthPurpose::Confirm;
    }

    public function returnPath(): string
    {
        return $this->purpose->returnPath();
    }

    /** @return array{provider: string, subject: string, email: ?string, verified: bool}|null */
    public function registrationData(): ?array
    {
        $identity = $this->registrationIdentity;
        if ($identity === null) {
            return null;
        }

        return [
            'provider' => $identity->provider->value,
            'subject' => $identity->subject(),
            'email' => $identity->email()?->value,
            'verified' => $identity->emailVerified,
        ];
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
