<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

enum OAuthPurpose: string
{
    case Login = 'login';
    case Restore = 'restore';
    case Link = 'link';
    case Confirm = 'confirm';

    public function returnPath(): string
    {
        return match ($this) {
            self::Login, self::Restore => '/auth/complete',
            self::Link, self::Confirm => '/settings/security',
        };
    }
}
