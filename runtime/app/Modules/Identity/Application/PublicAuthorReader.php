<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

interface PublicAuthorReader
{
    /** @return list<PublicProfileData> */
    public function byIds(AuthorSelection $selection): array;
}
