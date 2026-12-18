<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

interface OAuthClock
{
    public function now(): int;
}
