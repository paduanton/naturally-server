<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\RestoreAccount;
use App\Modules\Identity\Application\AccountRestoreInput;
use App\Modules\Identity\Application\RestorationDenied;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Infrastructure\RestorationTokenRepository;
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
final class RestorationNoticeTest extends AccountNoticeTestCase
{
    public function testMailRestorationSendsOneAlertOnlyAfterCommit():void
    {
        [$user]=$this->actor();$user->delete();
        $token=$this->app->make(RestorationTokenRepository::class)->create($user);
        $input=new AccountRestoreInput($user->email,$token,bin2hex(random_bytes(24)));$case=$this->app->make(RestoreAccount::class);
        DB::beginTransaction();try{$case->handle($input);Mail::assertNothingSent();}finally{DB::rollBack();}
        self::assertTrue($user->fresh()->trashed());Mail::assertNothingSent();
        DB::beginTransaction();try{$case->handle($input);Mail::assertNothingSent();DB::commit();}finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        self::assertFalse($user->fresh()->trashed());$this->assertOnlyNotice(AccountNoticeKind::AccountRestored,$user->email);
        try{$case->handle($input);self::fail('Restoration proof reused.');}catch(RestorationDenied){}
        $this->assertOnlyNotice(AccountNoticeKind::AccountRestored,$user->email);
    }
    public function testInvalidRestorationDoesNotTellAnUnrelatedMailboxAboutTheAccount():void
    {
        [$user]=$this->actor();$user->delete();
        try{$this->app->make(RestoreAccount::class)->handle(new AccountRestoreInput($user->email,bin2hex(random_bytes(32)),bin2hex(random_bytes(24))));self::fail('Invalid restoration accepted.');}
        catch(RestorationDenied){}
        self::assertTrue($user->fresh()->trashed());Mail::assertNothingSent();
    }
}
