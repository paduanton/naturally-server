<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\OAuthClock;
use Illuminate\Support\Facades\Date;

final class FrameworkOAuthClock implements OAuthClock
{
    public function now(): int
    {
        return Date::now()->getTimestamp();
    }
}
