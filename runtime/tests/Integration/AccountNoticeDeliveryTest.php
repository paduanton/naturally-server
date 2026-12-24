<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Infrastructure\AccountNoticeMail;
use App\Modules\Identity\Infrastructure\NativeAccountNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class AccountNoticeDeliveryTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE='Identity';
    public function testNoticesUseOnlyTheSelectedRecipientAndStaticSafeContent(): void
    {
        Mail::fake();
        $notices=$this->app->make(AccountNotices::class);
        foreach (AccountNoticeKind::cases() as $kind) { $notices->afterCommit($kind,EmailAddress::fromString('recipient@example.test')); }
        Mail::assertSentCount(4);
        foreach (AccountNoticeKind::cases() as $kind) {
            Mail::assertSent(AccountNoticeMail::class,function($mail) use($kind):bool {
                if ($mail->kind!==$kind) {return false;}
                self::assertTrue($mail->hasTo('recipient@example.test'));
                $html=$mail->render();
                self::assertNotEmpty($mail->subject);
                self::assertStringNotContainsString('recipient@example.test',$html);
                self::assertStringNotContainsString('token=',$html);
                self::assertStringNotContainsString('password=',$html);
                self::assertStringContainsString('https://naturally.test/auth/login',$html);
                ob_start();var_dump($mail);$debug=ob_get_clean();
                self::assertStringNotContainsString('recipient@example.test',$debug);
                return true;
            });
        }
    }
    public function testOnlyOutermostCommitDeliversAndNestedRollbackDropsItsNotice():void
    {
        Mail::fake();$notice=$this->app->make(AccountNotices::class);$email=EmailAddress::fromString('recipient@example.test');
        DB::beginTransaction();
        try{
            $notice->afterCommit(AccountNoticeKind::Welcome,$email);
            DB::beginTransaction();$notice->afterCommit(AccountNoticeKind::PasswordChanged,$email);DB::rollBack();
            Mail::assertNothingSent();DB::commit();
        }finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        Mail::assertSentCount(1);
        Mail::assertSent(AccountNoticeMail::class,fn($mail)=>$mail->kind===AccountNoticeKind::Welcome);
        DB::beginTransaction();$notice->afterCommit(AccountNoticeKind::AccountRestored,$email);DB::rollBack();
        Mail::assertSentCount(1);
    }
    public function testTransportFailureDoesNotThrowOrLogItsRecipientOrException():void
    {
        $mailer=$this->createStub(\Illuminate\Contracts\Mail\Mailer::class);
        $mailer->method('send')->willThrowException(new \Symfony\Component\Mailer\Exception\TransportException('Untrusted transport details'));
        $logger=$this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Account notice delivery unavailable.',[]);
        (new NativeAccountNotices($mailer,$logger))->afterCommit(AccountNoticeKind::PasswordChanged,EmailAddress::fromString('recipient@example.test'));
    }
    public function testNoticeCannotBeSerializedWithItsRecipient():void
    {
        $mail=(new AccountNoticeMail(AccountNoticeKind::EmailChanged))->to('recipient@example.test');
        $this->expectException(\LogicException::class);serialize($mail);
    }
}
