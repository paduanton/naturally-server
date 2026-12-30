<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\OAuth;

use Laravel\Socialite\Two\GoogleProvider;

final class GoogleAuthorizationCode extends GoogleProvider
{
    use AuthorizationCodeGuard;

    protected function getUserByToken(#[\SensitiveParameter] $token): array
    {
        return $this->identityClaims(parent::getUserByToken($token), 'sub');
    }

    protected function isJwtToken(#[\SensitiveParameter] $token): bool
    {
        // Identity is fetched through UserInfo with the exchanged access token.
        return false;
    }
}
