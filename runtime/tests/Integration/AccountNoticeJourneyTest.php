<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Infrastructure\AccountNoticeMail;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\RestorationTokenRepository;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class AccountNoticeJourneyTest extends BrowserTestCase
{
    private function notices(AccountNoticeKind $kind):int
    {
        return Mail::sent(AccountNoticeMail::class)->filter(fn($mail)=>$mail->kind===$kind&&$mail->hasTo('journey@example.test'))->count();
    }
    public function testHttpJourneyKeepsNoticesAndSessionRevocationsConsistent():void
    {
        Mail::fake();$password=bin2hex(random_bytes(24));$this->bootstrapBrowser();
        $created=$this->browser('POST','/api/v1/auth/register',['name'=>'Journey Person','username'=>'journey.user','email'=>'journey@example.test','password'=>$password,'password_confirmation'=>$password])->assertCreated();
        $id=$created->json('data.id');self::assertSame(1,$this->notices(AccountNoticeKind::Welcome));
        $this->browser('POST','/api/v1/auth/password/confirm',['password'=>$password])->assertNoContent();
        $next=bin2hex(random_bytes(24));$this->browser('PUT','/api/v1/auth/password',['password'=>$next,'password_confirmation'=>$next])->assertNoContent();
        self::assertSame(1,$this->notices(AccountNoticeKind::PasswordChanged));$this->browser('GET','/api/v1/auth/me')->assertUnauthorized();
        $user=User::findOrFail($id);$token=$this->app->make('auth.password')->broker()->getRepository()->create($user);
        $reset=bin2hex(random_bytes(24));$this->bootstrapBrowser();
        $this->browser('POST','/api/v1/auth/password/reset',['email'=>$user->email,'token'=>$token,'password'=>$reset,'password_confirmation'=>$reset])->assertNoContent();
        self::assertSame(2,$this->notices(AccountNoticeKind::PasswordChanged));
        $this->bootstrapBrowser();$this->browser('POST','/api/v1/auth/login',['email'=>$user->email,'password'=>$reset])->assertNoContent();
        $this->browser('DELETE','/api/v1/users/me')->assertNoContent();$this->browser('GET','/api/v1/users/journey.user')->assertNotFound();
        $deleted=User::withTrashed()->findOrFail($id);$proof=$this->app->make(RestorationTokenRepository::class)->create($deleted);
        $restored=bin2hex(random_bytes(24));$this->bootstrapBrowser();
        $response=$this->browser('POST','/api/v1/auth/account/restore',['email'=>$user->email,'token'=>$proof,'password'=>$restored,'password_confirmation'=>$restored])->assertNoContent();
        self::assertSame(1,$this->notices(AccountNoticeKind::AccountRestored));self::assertSame('',$response->getContent());
        $this->browser('GET','/api/v1/auth/me')->assertUnauthorized();
        $this->browser('GET','/api/v1/users/journey.user')->assertOk()->assertExactJson(['data'=>['id'=>$id,'name'=>'Journey Person','username'=>'journey.user']]);
        Mail::assertSentCount(4);
    }
}
