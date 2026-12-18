<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\EmailAddress;

use App\Modules\Identity\Application\AccountData;
use App\Modules\Identity\Application\NewAccountData;
use App\Modules\Identity\Application\RegistrationConflict;
use App\Modules\Identity\Application\RegistrationStore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

final class EloquentRegistrationStore implements RegistrationStore
{
    public function __construct(private readonly AccountNotices $notices) {}

    public function register(NewAccountData $account): AccountData
    {
        try {
            $user = new User();
            $user->forceFill(['name' => $account->name->value, 'username' => $account->username->value, 'email' => $account->email->value, 'password' => Hash::make($account->password->reveal())]);
            $user->save();
            $this->notices->afterCommit(AccountNoticeKind::Welcome,$account->email);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new RegistrationConflict();
            }
            throw $exception;
        }
        return new AccountData($user->id, $user->name, $user->username, $user->email, $user->email_verified_at !== null);
    }
}
