<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\ResetPassword;
use App\Modules\Identity\Application\PasswordResetInput;
use App\Modules\Identity\Application\RecoveryDenied;
use App\Modules\Identity\Application\AccountNoticeKind;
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
final class RecoveryNoticeTest extends AccountNoticeTestCase
{
    public function testResetAlertFollowsSingleUseProofCommitAndNeverAnOuterRollback():void
    {
        [$user]=$this->actor();$before=$user->password;
        $token=$this->app->make('auth.password')->broker()->getRepository()->create($user);
        $input=new PasswordResetInput($user->email,$token,bin2hex(random_bytes(24)));
        $reset=$this->app->make(ResetPassword::class);
        DB::beginTransaction();try{$reset->handle($input);Mail::assertNothingSent();}finally{DB::rollBack();}
        self::assertTrue(hash_equals($before,$user->fresh()->password));Mail::assertNothingSent();
        DB::beginTransaction();try{$reset->handle($input);Mail::assertNothingSent();DB::commit();}finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        $this->assertOnlyNotice(AccountNoticeKind::PasswordChanged,$user->email);
        try{$reset->handle($input);self::fail('Recovery proof reused.');}catch(RecoveryDenied){}
        $this->assertOnlyNotice(AccountNoticeKind::PasswordChanged,$user->email);
    }
    public function testWrongProofAndForeignMailboxNeverSendPasswordAlerts():void
    {
        [$owner]=$this->actor();[$other]=$this->actor();
        $token=$this->app->make('auth.password')->broker()->getRepository()->create($owner);
        foreach([[$other->email,$token],[$owner->email,bin2hex(random_bytes(32))]]as[$email,$proof]){
            try{$this->app->make(ResetPassword::class)->handle(new PasswordResetInput($email,$proof,bin2hex(random_bytes(24))));self::fail('Foreign proof accepted.');}
            catch(RecoveryDenied){}
        }
        Mail::assertNothingSent();
    }
}
