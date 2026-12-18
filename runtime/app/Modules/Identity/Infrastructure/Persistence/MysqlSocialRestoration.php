<?php
declare(strict_types=1);
namespace App\Modules\Identity\Infrastructure\Persistence;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Application\SocialRestoration;
use App\Modules\Identity\Application\SocialSignInData;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\LoginMethods;
use Illuminate\Support\Facades\DB;
final class MysqlSocialRestoration implements SocialRestoration
{
    public function __construct(private readonly AccountNotices $notices) {}

    public function restore(SocialIdentity $identity): SocialSignInData
    {
        $notices = $this->notices;
        return DB::transaction(static function () use ($notices, $identity): SocialSignInData {
            $candidate=SocialAccount::query()->where('provider',$identity->provider->value)->where('provider_user_id',$identity->subject())->first(['user_id']);
            if($candidate===null){throw new OAuthDenied();}
            $user=User::withTrashed()->lockForUpdate()->find($candidate->user_id);
            if($user===null){throw new OAuthDenied();}
            $method=SocialAccount::query()->where('user_id',$user->id)->where('provider',$identity->provider->value)->where('provider_user_id',$identity->subject())->lockForUpdate()->first(['id']);
            if($method===null){throw new OAuthDenied();}
            LoginMethods::assertSocialRestorationAllowed($user->trashed(),$user->password!==null);
            $user->restore();
            foreach(['account_restoration_tokens','password_reset_tokens']as$table){DB::table($table)->where('email',$user->email)->delete();}
            DB::table('sessions')->where('user_id',$user->id)->delete();
            $notices->afterCommit(AccountNoticeKind::AccountRestored,EmailAddress::fromString($user->email));
            return new SocialSignInData((int)$user->id,(int)$method->id);
        },3);
    }
}
