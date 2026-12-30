<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\ActiveAccountLock;
use Illuminate\Support\Facades\DB;
use LogicException;

final class MysqlActiveAccountLock implements ActiveAccountLock
{
    public function exists(int $id): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Account visibility lock requires a transaction.');
        }

        return User::query()->sharedLock()->find($id, ['id']) !== null;
    }
}
