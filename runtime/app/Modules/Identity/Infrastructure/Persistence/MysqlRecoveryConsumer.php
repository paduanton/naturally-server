<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;

use App\Modules\Identity\Application\RecoveryConsumer;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\RecoveryToken;
use App\Modules\Identity\Domain\NewPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;

final class MysqlRecoveryConsumer implements RecoveryConsumer
{
    public function __construct(private readonly AccountNotices $notices) {}

    public function consume(EmailAddress $email, #[\SensitiveParameter] RecoveryToken $token, #[\SensitiveParameter] NewPassword $password): bool
    {
        $notices = $this->notices;
        return app(Timebox::class)->call(static fn (): bool => DB::transaction(static function () use ($notices, $email, $token, $password): bool {
            $user = User::query()->where('email', $email->value)->lockForUpdate()->first();
            if ($user === null || $user->password === null) { return false; }
            $record = DB::table('password_reset_tokens')->where('email', $user->email)->lockForUpdate()->first();
            if ($record === null || $record->created_at === null) { return false; }
            $createdAt = Date::parse($record->created_at)->getTimestamp();
            $now = Date::now()->getTimestamp();
            if ($createdAt > $now || $now - $createdAt >= 1800 || !Hash::check($token->reveal(), $record->token)) { return false; }
            $user->forceFill(['password' => Hash::make($password->reveal())])->save();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $notices->afterCommit(AccountNoticeKind::PasswordChanged,EmailAddress::fromString($user->email));
            return true;
        }), 200000);
    }
}
