<?php
declare(strict_types=1);
namespace App\Modules\Identity\Infrastructure\Persistence;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Application\LocalPasswordEstablishment;
use App\Modules\Identity\Application\SocialCredentialProof;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Domain\LoginMethods;
use App\Modules\Identity\Domain\NewPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class MysqlLocalPasswordEstablishment implements LocalPasswordEstablishment
{
    public function __construct(private readonly AccountNotices $notices) {}

    public function establish(SocialCredentialProof $proof, NewPassword $password): void
    {
        $notices = $this->notices;
        DB::transaction(static function () use ($notices, $proof, $password): void {
            SessionOwnerLock::acquire($proof->actor);
            $user = User::query()->findOrFail($proof->actor->actorId);
            $method = SocialAccount::query()->where('user_id', $user->id)->whereKey($proof->methodId)->lockForUpdate()->first(['id']);
            if ($method === null) { throw new OAuthDenied(); }
            LoginMethods::assertLocalCreationAllowed($user->password !== null, $user->email_verified_at !== null);
            $user->forceFill(['password'=>Hash::make($password->reveal())])->save();
            foreach (['password_reset_tokens', 'account_restoration_tokens'] as $table) { DB::table($table)->where('email', $user->email)->delete(); }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $notices->afterCommit(AccountNoticeKind::PasswordChanged,EmailAddress::fromString($user->email));
        }, 3);
    }
}
