<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SocialIdentity;

interface SocialLinkStore
{
    public function connectForSession(SessionActor $actor, SocialIdentity $identity): SocialAccountData;
}
