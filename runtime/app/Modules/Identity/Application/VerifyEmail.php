<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class VerifyEmail
{
    public function __construct(private EmailVerificationStore $store) {}

    public function handle(EmailVerificationInput $input): void
    {
        if ($input->actorId !== $input->targetId
            || ($input->session !== null && $input->session->actorId !== $input->actorId)
            || !$this->store->verifyCurrentEmail($input)) {
            throw new EmailVerificationDenied();
        }
    }
}
