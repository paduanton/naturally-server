<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

interface ActiveAccountLock
{
    /** Hold a shared lock on the active account until the caller's transaction ends. */
    public function exists(int $id): bool;
}
