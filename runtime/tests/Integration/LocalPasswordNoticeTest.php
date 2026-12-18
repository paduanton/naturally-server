<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\EstablishLocalPassword;
use App\Modules\Identity\Application\SocialCredentialProof;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\AccountNoticeKind;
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
final class LocalPasswordNoticeTest extends AccountNoticeTestCase
{
    public function testLocalCredentialAlertRequiresACommittedFreshOwnedProof():void
    {
        [$user,$sid]=$this->actor(false);$method=SocialAccount::factory()->create(['user_id'=>$user->id]);
        $proof=new SocialCredentialProof(new SessionActor($user->id,$sid),$method->id,time());
        $case=$this->app->make(EstablishLocalPassword::class);$password=bin2hex(random_bytes(24));
        DB::beginTransaction();try{$case->handle($proof,$password);Mail::assertNothingSent();}finally{DB::rollBack();}
        self::assertNull($user->fresh()->password);Mail::assertNothingSent();
        DB::beginTransaction();try{$case->handle($proof,$password);Mail::assertNothingSent();DB::commit();}finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        $this->assertOnlyNotice(AccountNoticeKind::PasswordChanged,$user->email);
        try{$case->handle($proof,bin2hex(random_bytes(24)));self::fail('Revoked proof reused.');}catch(InactiveSession){}
        $this->assertOnlyNotice(AccountNoticeKind::PasswordChanged,$user->email);
    }
    public function testForeignSocialMethodCannotTriggerACredentialAlert():void
    {
        [$user,$sid]=$this->actor(false);[$other]=$this->actor(false);
        $method=SocialAccount::factory()->create(['user_id'=>$other->id]);
        try{$this->app->make(EstablishLocalPassword::class)->handle(new SocialCredentialProof(new SessionActor($user->id,$sid),$method->id,time()),bin2hex(random_bytes(24)));self::fail('Foreign method accepted.');}
        catch(\App\Modules\Identity\Application\OAuthDenied){}
        self::assertNull($user->fresh()->password);Mail::assertNothingSent();
    }
}
