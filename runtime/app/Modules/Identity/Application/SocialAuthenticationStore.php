<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SocialIdentity;

interface SocialAuthenticationStore
{
    public function assertActive(SessionActor $actor): void;

    public function actorForIdentity(SocialIdentity $identity): ?SocialSignInData;

    public function confirm(SessionActor $actor, SocialIdentity $identity): int;

    public function isMethodCurrent(int $actorId, int $methodId): bool;
}
