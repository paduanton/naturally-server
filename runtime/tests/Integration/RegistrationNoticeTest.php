<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\RegisterAccount;
use App\Modules\Identity\Application\RegistrationInput;
use App\Modules\Identity\Application\RegistrationConflict;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Infrastructure\AccountNoticeMail;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RegistrationNoticeTest extends BrowserTestCase
{
    private function register(): \App\Modules\Identity\Application\AccountData
    {
        return $this->app->make(RegisterAccount::class)->handle(new RegistrationInput('New Person','new.person','new@example.test',bin2hex(random_bytes(24))));
    }
    public function testLocalWelcomeWaitsForTheOuterCommitAndDoesNotRepeatOnConflict():void
    {
        Mail::fake(); DB::beginTransaction();
        try{$result=$this->register();Mail::assertNothingSent();DB::commit();}
        finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        Mail::assertSentCount(1);
        Mail::assertSent(AccountNoticeMail::class,fn($mail)=>$mail->kind===AccountNoticeKind::Welcome&&$mail->hasTo($result->email));
        try{$this->register();self::fail('Duplicate registration accepted.');}catch(RegistrationConflict){}
        Mail::assertSentCount(1);self::assertSame(1,User::count());
    }
    public function testOuterRollbackLeavesNoAccountOrWelcome():void
    {
        Mail::fake();DB::beginTransaction();
        try{$this->register();Mail::assertNothingSent();}finally{DB::rollBack();}
        self::assertSame(0,User::count());Mail::assertNothingSent();
    }
    public function testRealTransportFailureKeepsTheCommittedAccountAndUsesASafeWarning():void
    {
        $config=$this->app->make('config');$config->set('mail.default','smtp');
        $config->set('mail.mailers.smtp',['transport'=>'smtp','host'=>'redis','port'=>1,'timeout'=>0.2,'require_tls'=>false]);
        $logger=$this->createMock(\Psr\Log\LoggerInterface::class);$logger->expects(self::once())->method('warning')->with('Account notice delivery unavailable.',[]);
        $this->app->instance(\Psr\Log\LoggerInterface::class,$logger);
        $result=$this->register();self::assertSame($result->id,User::sole()->id);
    }
    public function testHttpRegistrationIncludesWelcomeWithoutReturningMailOrCredentialData():void
    {
        Mail::fake();$password=bin2hex(random_bytes(24));$this->bootstrapBrowser();
        $response=$this->browser('POST','/api/v1/auth/register',['name'=>'New Person','username'=>'new.person','email'=>'new@example.test','password'=>$password,'password_confirmation'=>$password])->assertCreated();
        $response->assertExactJson(['data'=>['id'=>User::sole()->id]]);
        Mail::assertSent(AccountNoticeMail::class,fn($mail)=>$mail->kind===AccountNoticeKind::Welcome&&$mail->hasTo('new@example.test'));
        self::assertStringNotContainsString($password,$response->getContent());
    }
}
