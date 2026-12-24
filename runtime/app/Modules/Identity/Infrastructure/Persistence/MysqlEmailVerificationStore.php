<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;

use App\Modules\Identity\Application\EmailVerificationInput;
use App\Modules\Identity\Application\EmailVerificationStore;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final class MysqlEmailVerificationStore implements EmailVerificationStore
{
    public function verifyCurrentEmail(EmailVerificationInput $input): bool
    {
        return DB::transaction(static function () use ($input): bool {
            $user = $input->session === null
                ? User::query()->lockForUpdate()->find($input->actorId)
                : SessionOwnerLock::acquire($input->session);

            if ($user === null || !hash_equals(sha1($user->getEmailForVerification()), $input->emailDigest)
                || ($input->revision !== null && $user->email_verification_revision !== $input->revision)
                || ($input->expiresAt !== null && Date::now()->getTimestamp() > $input->expiresAt)) {
                return false;
            }

            if (!$user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => Date::now()])->save();
                DB::afterCommit(static fn () => event(new Verified($user)));
            }

            return true;
        });
    }
}
