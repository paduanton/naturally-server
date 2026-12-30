<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final readonly class EnrollmentToken
{
    private function __construct(#[\SensitiveParameter] private string $value) {}

    public static function fromString(#[\SensitiveParameter] string $value): self
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $value) !== 1) {
            throw new \InvalidArgumentException('Invalid mailbox verification token.');
        }

        return new self($value);
    }

    public function reveal(): string
    {
        return $this->value;
    }

    public function __debugInfo(): array
    {
        return ['token' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Mailbox verification tokens cannot be serialized.');
    }
}
