<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

interface SessionAuthorization
{
    /** Hold the active owner's locks until the caller's transaction commits or rolls back. */
    public function lock(SessionActor $actor): void;
}
