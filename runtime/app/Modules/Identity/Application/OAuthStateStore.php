<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\SocialProvider;

interface OAuthStateStore
{
    public function remember(
        OAuthContext $context,
        SocialProvider $provider,
        OAuthPurpose $purpose,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] ?string $verifier,
    ): void;

    public function consume(
        OAuthContext $context,
        SocialProvider $provider,
        #[\SensitiveParameter] string $state,
    ): OAuthPending;
}
