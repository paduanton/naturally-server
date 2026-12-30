<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\ChangePassword;
use App\Modules\Identity\Application\PasswordChangeInput;
use App\Modules\Identity\Application\InactiveSession;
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
final class PasswordChangeNoticeTest extends AccountNoticeTestCase
{
    public function testOnlyACommittedOwnedPasswordMutationSendsAnAlert():void
    {
        [$user,$sid]=$this->actor();[$other]=$this->actor();
        $change=$this->app->make(ChangePassword::class);
        try{$change->handle(new PasswordChangeInput($other->id,$sid,bin2hex(random_bytes(24))));self::fail('Foreign session accepted.');}catch(InactiveSession){}
        Mail::assertNothingSent();DB::beginTransaction();
        try{$change->handle(new PasswordChangeInput($user->id,$sid,bin2hex(random_bytes(24))));Mail::assertNothingSent();DB::commit();}
        finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        self::assertSame(0,DB::table('sessions')->where('user_id',$user->id)->count());
        $this->assertOnlyNotice(AccountNoticeKind::PasswordChanged,$user->email);
    }
    public function testRollbackRestoresThePasswordAndDropsTheNotice():void
    {
        [$user,$sid]=$this->actor();$before=$user->password;DB::beginTransaction();
        try{$this->app->make(ChangePassword::class)->handle(new PasswordChangeInput($user->id,$sid,bin2hex(random_bytes(24))));Mail::assertNothingSent();}
        finally{DB::rollBack();}
        self::assertTrue(hash_equals($before,$user->fresh()->password));
        self::assertSame(1,DB::table('sessions')->where('id',$sid)->count());Mail::assertNothingSent();
    }
}
