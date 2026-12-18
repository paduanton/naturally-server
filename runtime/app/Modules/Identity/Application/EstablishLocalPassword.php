<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\NewPassword;

final readonly class EstablishLocalPassword
{
    public function __construct(private LocalPasswordEstablishment $store, private OAuthClock $clock) {}

    public function handle(SocialCredentialProof $proof, #[\SensitiveParameter] string $password): void
    {
        $now = $this->clock->now();
        if ($proof->confirmedAt === null || $proof->confirmedAt > $now || $now - $proof->confirmedAt >= 900) {
            throw new OAuthDenied();
        }

        $this->store->establish($proof, NewPassword::fromString($password));
    }
}
