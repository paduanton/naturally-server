<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\SocialAccountDeleted;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SocialAuthenticationStore;
use App\Modules\Identity\Application\SocialSignInData;
use App\Modules\Identity\Domain\SocialIdentity;
use Illuminate\Support\Facades\DB;

final class MysqlSocialAuthenticationStore implements SocialAuthenticationStore
{
    public function assertActive(SessionActor $actor): void
    {
        DB::transaction(static fn () => SessionOwnerLock::acquire($actor), 3);
    }

    public function actorForIdentity(SocialIdentity $identity): ?SocialSignInData
    {
        return DB::transaction(function () use ($identity): ?SocialSignInData {
            $candidate = SocialAccount::query()
                ->where('provider', $identity->provider->value)
                ->where('provider_user_id', $identity->subject())
                ->first(['user_id']);
            if ($candidate === null) {
                return null;
            }

            $user = User::withTrashed()->lockForUpdate()->find($candidate->user_id);
            if ($user === null) {
                throw new OAuthDenied();
            }

            $method = $this->ownedMethod($user->id, $identity);
            if ($user->trashed()) {
                throw new SocialAccountDeleted();
            }

            return new SocialSignInData($user->id, $method);
        }, 3);
    }

    public function confirm(SessionActor $actor, SocialIdentity $identity): int
    {
        return DB::transaction(function () use ($actor, $identity): int {
            $user = SessionOwnerLock::acquire($actor);

            return $this->ownedMethod($user->id, $identity);
        }, 3);
    }

    public function isMethodCurrent(int $actorId, int $methodId): bool
    {
        return SocialAccount::query()
            ->whereKey($methodId)
            ->whereIn('user_id', User::query()->select('id')->whereKey($actorId))
            ->exists();
    }

    private function ownedMethod(int $actorId, SocialIdentity $identity): int
    {
        $method = SocialAccount::query()
            ->where('user_id', $actorId)
            ->where('provider', $identity->provider->value)
            ->where('provider_user_id', $identity->subject())
            ->lockForUpdate()
            ->first(['id']);
        if ($method === null) {
            throw new OAuthDenied();
        }

        return $method->id;
    }
}
