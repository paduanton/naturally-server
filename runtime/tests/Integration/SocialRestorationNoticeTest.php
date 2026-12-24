<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\RestoreSocialAccount;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\AccountNoticeTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SocialRestorationNoticeTest extends AccountNoticeTestCase
{
    public function testSocialRestoreAlertsTheStoredMailboxOnlyAfterCommit():void
    {
        [$user]=$this->actor(false);$method=SocialAccount::factory()->create(['user_id'=>$user->id,'provider'=>'google']);$user->delete();
        $proof=SocialIdentity::fromProvider(SocialProvider::Google,$method->getRawOriginal('provider_user_id'),'provider-supplied@example.test',false);
        $case=$this->app->make(RestoreSocialAccount::class);
        DB::beginTransaction();try{$case->handle($proof);Mail::assertNothingSent();}finally{DB::rollBack();}
        self::assertTrue($user->fresh()->trashed());Mail::assertNothingSent();
        DB::beginTransaction();try{$case->handle($proof);Mail::assertNothingSent();DB::commit();}finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        self::assertNull($user->fresh()->password);$this->assertOnlyNotice(AccountNoticeKind::AccountRestored,$user->email);
        try{$case->handle($proof);self::fail('Active account restored again.');}catch(\DomainException){}
        $this->assertOnlyNotice(AccountNoticeKind::AccountRestored,$user->email);
    }
    public function testEmailCoincidenceWithoutAnOwnedMethodCannotRestoreOrSendMail():void
    {
        [$user]=$this->actor(false);$user->delete();
        try{$this->app->make(RestoreSocialAccount::class)->handle(SocialIdentity::fromProvider(SocialProvider::Google,'unknown-subject',$user->email,true));self::fail('Email coincidence accepted.');}
        catch(OAuthDenied){}
        self::assertTrue($user->fresh()->trashed());Mail::assertNothingSent();
    }
}
