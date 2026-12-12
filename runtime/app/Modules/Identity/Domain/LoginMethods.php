<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final class LoginMethods
{
    public static function assertSocialRestorationAllowed(bool $deleted, bool $hasLocalPassword): void
    {
        if (!$deleted || $hasLocalPassword) {
            throw new \DomainException('Social restoration is unavailable.');
        }
    }

    public static function assertLocalCreationAllowed(bool $hasLocalPassword, bool $verifiedMailbox): void
    {
        if ($hasLocalPassword || !$verifiedMailbox) {
            throw new \DomainException('Local credentials cannot be established.');
        }
    }

    public static function assertRemovable(bool $hasLocalPassword, int $socialMethods): void
    {
        if (!$hasLocalPassword && $socialMethods <= 1) {
            throw new LastLoginMethodRemovalDenied();
        }
    }
}
