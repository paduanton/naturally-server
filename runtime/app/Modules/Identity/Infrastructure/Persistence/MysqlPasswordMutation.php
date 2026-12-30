<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\EmailAddress;

use App\Modules\Identity\Application\CredentialChangeDenied;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\PasswordMutation;
use App\Modules\Identity\Domain\NewPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class MysqlPasswordMutation implements PasswordMutation
{
    public function __construct(private readonly AccountNotices $notices) {}

    public function replaceForSession(int $actorId, string $sessionId, NewPassword $password): void
    {
        $notices = $this->notices;
        DB::transaction(static function () use ($notices, $actorId, $sessionId, $password): void {
            $user = User::query()->lockForUpdate()->find($actorId);
            $session = DB::table('sessions')->where('user_id', $actorId)->where('id', $sessionId)->lockForUpdate()->first(['id']);
            if ($user === null || $session === null) { throw new InactiveSession(); }
            if ($user->password === null) { throw new CredentialChangeDenied(); }
            $user->forceFill(['password' => Hash::make($password->reveal())])->save();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('sessions')->where('user_id', $actorId)->delete();
            $notices->afterCommit(AccountNoticeKind::PasswordChanged,EmailAddress::fromString($user->email));
        });
    }
}
