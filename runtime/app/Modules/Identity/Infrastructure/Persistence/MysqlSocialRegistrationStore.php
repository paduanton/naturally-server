<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\RegistrationConflict;
use App\Modules\Identity\Application\SocialRegistrationStore;
use App\Modules\Identity\Application\SocialSignInData;
use App\Modules\Identity\Domain\VerifiedSocialRegistration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class MysqlSocialRegistrationStore implements SocialRegistrationStore
{
    public function register(#[\SensitiveParameter] VerifiedSocialRegistration $registration): SocialSignInData
    {
        try {
            return DB::transaction(static function () use ($registration): SocialSignInData {
                $user = new User();
                $user->forceFill([
                    'name' => $registration->name->value,
                    'username' => $registration->username->value,
                    'email' => $registration->email->value,
                    'password' => null,
                    'email_verified_at' => Date::now(),
                ])->save();

                $method = new SocialAccount();
                $method->forceFill([
                    'user_id' => $user->id,
                    'provider' => $registration->identity->provider->value,
                    'provider_user_id' => $registration->identity->subject(),
                ])->save();

                return new SocialSignInData($user->id, $method->id);
            }, 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new RegistrationConflict();
            }
            throw $exception;
        }
    }
}
