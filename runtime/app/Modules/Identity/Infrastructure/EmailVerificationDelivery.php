<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\VerificationDelivery;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class EmailVerificationDelivery implements VerificationDelivery
{
    public function sendForActor(int $actorId): void
    {
        DB::afterCommit(static function () use ($actorId): void {
            $user = DB::transaction(static function () use ($actorId): ?User {
                $current = User::query()->lockForUpdate()->find($actorId);
                if ($current === null || $current->hasVerifiedEmail()) {
                    return null;
                }

                $current->increment('email_verification_revision');

                return $current;
            });
            if ($user === null) {
                return;
            }
            try { $user->notify(new VerifyEmail()); }
            catch (TransportExceptionInterface) { Log::warning('Verification mail delivery unavailable.'); }
        });
    }
}
