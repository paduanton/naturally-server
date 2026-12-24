<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\ChangeEmail;
use App\Modules\Identity\Application\EmailChangeInput;
use App\Modules\Identity\Application\AccountDetailsUnavailable;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Infrastructure\AccountNoticeMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\AccountNoticeTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class EmailChangeNoticeTest extends AccountNoticeTestCase
{
    public function testCommittedEmailChangeAlertsThePreviousMailboxWithoutRevealingTheNextOne():void
    {
        Notification::fake();[$user,$sid]=$this->actor();$old=$user->email;
        $input=new EmailChangeInput($user->id,$sid,'next@example.test');$case=$this->app->make(ChangeEmail::class);
        DB::beginTransaction();try{$case->handle($input);Mail::assertNothingSent();Notification::assertNothingSent();}finally{DB::rollBack();}
        self::assertSame($old,$user->fresh()->email);Mail::assertNothingSent();Notification::assertNothingSent();
        DB::beginTransaction();try{$case->handle($input);Mail::assertNothingSent();DB::commit();}finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        $this->assertOnlyNotice(AccountNoticeKind::EmailChanged,$old);
        Mail::assertSent(AccountNoticeMail::class,function($mail):bool {
            self::assertFalse($mail->hasTo('next@example.test'));
            self::assertStringNotContainsString('next@example.test',$mail->render());return true;
        });
        Notification::assertSentTo($user->fresh(),\Illuminate\Auth\Notifications\VerifyEmail::class);
        self::assertSame(0,DB::table('sessions')->where('user_id',$user->id)->count());
    }
    public function testNoopAndConflictingEmailChangesNeverSendAnAlert():void
    {
        Notification::fake();[$user,$sid]=$this->actor();[$other]=$this->actor();$case=$this->app->make(ChangeEmail::class);
        self::assertFalse($case->handle(new EmailChangeInput($user->id,$sid,strtoupper($user->email))));
        try{$case->handle(new EmailChangeInput($user->id,$sid,$other->email));self::fail('Duplicate email accepted.');}catch(AccountDetailsUnavailable){}
        Mail::assertNothingSent();Notification::assertNothingSent();self::assertSame($user->email,$user->fresh()->email);
    }
}
