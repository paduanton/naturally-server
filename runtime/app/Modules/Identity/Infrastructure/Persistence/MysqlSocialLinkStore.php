<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SocialAccountData;
use App\Modules\Identity\Application\SocialLinkStore;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialIdentityConflict;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class MysqlSocialLinkStore implements SocialLinkStore
{
    public function connectForSession(SessionActor $actor, SocialIdentity $identity): SocialAccountData
    {
        return DB::transaction(static function () use ($actor, $identity): SocialAccountData {
            $user = SessionOwnerLock::acquire($actor);
            $account = SocialAccount::query()
                ->where('provider', $identity->provider->value)
                ->where('provider_user_id', $identity->subject())
                ->lockForUpdate()
                ->first(['id', 'user_id', 'provider', 'created_at']);

            if ($account !== null && $account->user_id !== $user->id) {
                throw new SocialIdentityConflict();
            }

            if ($account === null) {
                $account = new SocialAccount();
                $account->forceFill([
                    'user_id' => $user->id,
                    'provider' => $identity->provider->value,
                    'provider_user_id' => $identity->subject(),
                ]);

                try {
                    $account->save();
                } catch (QueryException $exception) {
                    if ((int) ($exception->errorInfo[1] ?? 0) === 1062
                        && str_contains($exception->errorInfo[2] ?? '', 'social_identity_unique')) {
                        throw new SocialIdentityConflict();
                    }

                    throw $exception;
                }

                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->where('id', '<>', $actor->sessionId())
                    ->delete();
            }

            return new SocialAccountData($account->id, $account->provider->value, $account->created_at?->toIso8601String());
        }, 3);
    }
}
