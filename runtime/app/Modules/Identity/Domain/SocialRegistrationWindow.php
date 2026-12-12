<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

final class SocialRegistrationWindow
{
    private const int LIFETIME_SECONDS = 600;

    public static function expiration(int $issuedAt, int $now): int
    {
        if ($issuedAt < 1 || $issuedAt > $now || $issuedAt > PHP_INT_MAX - self::LIFETIME_SECONDS) {
            throw new \InvalidArgumentException('Pending registration proof is unavailable.');
        }
        $expiresAt = $issuedAt + self::LIFETIME_SECONDS;
        if ($expiresAt <= $now) {
            throw new \InvalidArgumentException('Pending registration proof is unavailable.');
        }

        return $expiresAt;
    }
}
