<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\AuthorSelection;
use App\Modules\Identity\Application\PublicAuthorReader;
use App\Modules\Identity\Application\PublicProfileData;

final class MysqlPublicAuthorReader implements PublicAuthorReader
{
    public function byIds(AuthorSelection $selection): array
    {
        return User::query()->whereIn('id', $selection->ids)->orderBy('id')->get(['id', 'name', 'username'])
            ->map(static fn (User $user): PublicProfileData => new PublicProfileData($user->id, $user->name, $user->username))
            ->all();
    }
}
