<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SessionAuthorization;
use Illuminate\Support\Facades\DB;
use LogicException;

final class MysqlSessionAuthorization implements SessionAuthorization
{
    public function lock(SessionActor $actor): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Session authorization requires the operation transaction.');
        }

        SessionOwnerLock::acquire($actor);
    }
}
