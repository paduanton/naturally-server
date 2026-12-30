<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

final readonly class SocialRegistrationData
{
    public function __construct(public string $provider, public ?string $email, public bool $emailVerified) {}
}
