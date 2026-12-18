<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;

final readonly class MailboxGrant
{
    public function __construct(
        #[\SensitiveParameter] private EmailAddress $email,
        #[\SensitiveParameter] private EnrollmentToken $reference,
    ) {}

    public function email(): EmailAddress
    {
        return $this->email;
    }

    public function reference(): EnrollmentToken
    {
        return $this->reference;
    }

    public function referenceForSession(): string
    {
        return $this->reference->reveal();
    }

    public function __debugInfo(): array
    {
        return ['grant' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Mailbox grants cannot be serialized.');
    }
}
