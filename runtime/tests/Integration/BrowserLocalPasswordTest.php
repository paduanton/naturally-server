<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
use Tests\Support\FakeOAuthProvider;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class BrowserLocalPasswordTest extends BrowserTestCase
{
    private FakeOAuthProvider $provider;
    protected function setUp(): void { parent::setUp();$this->provider=new FakeOAuthProvider();$this->provider->identity=SocialIdentity::fromProvider(SocialProvider::Google,bin2hex(random_bytes(16)),'person@example.test',true);$this->app->instance(OAuthProvider::class,$this->provider); }
    protected function tearDown(): void {try{foreach($this->provider->authorizations as$a){Redis::connection('cache')->del('identity:oauth:'.hash_hmac('sha256',$a->state(),config('app.key')));}}finally{parent::tearDown();}}
    private function oauth(string $purpose): void
    {
        $r=$this->browser('POST','/api/v1/auth/social/google/'.$purpose)->assertOk();parse_str(parse_url($r->json('data.authorization_url'),PHP_URL_QUERY),$q);
        $this->browser('GET','/api/v1/auth/social/google/callback?'.http_build_query(['state'=>$q['state'],'code'=>bin2hex(random_bytes(16))]))->assertStatus(303);
    }
    private function actor(bool $confirmed = true, bool $verified = true): User
    {
        $u=User::factory()->socialOnly()->create(['email_verified_at'=>$verified?Date::now():null]);SocialAccount::factory()->create(['user_id'=>$u->id,'provider'=>'google','provider_user_id'=>$this->provider->identity->subject()]);
        $this->bootstrapBrowser();$this->oauth('authorization');if($confirmed){$this->oauth('confirmation');}return $u;
    }
    private function credentials(): array { $p=bin2hex(random_bytes(24));return ['password'=>$p,'password_confirmation'=>$p]; }
    public function testCreationLogsOutAllSessionsAndEnablesExplicitLocalLoginAndLastSocialUnlink(): void
    {
        $u=$this->actor();$data=$this->credentials();$old=$this->browserCookies;
        $this->browser('POST','/api/v1/auth/password',$data)->assertNoContent()->assertHeader('Cache-Control','no-store, private');
        $this->browser('GET','/api/v1/auth/me')->assertUnauthorized();$fresh=$this->browserCookies;$this->browserCookies=$old;$this->browser('GET','/api/v1/auth/me')->assertUnauthorized();$this->browserCookies=$fresh;
        $this->bootstrapBrowser();$this->browser('POST','/api/v1/auth/login',['email'=>$u->email,'password'=>$data['password']])->assertNoContent();
        $this->browser('DELETE','/api/v1/users/me/social-accounts/'.SocialAccount::firstOrFail()->id)->assertNoContent();
        $this->browser('GET','/api/v1/auth/me')->assertOk()->assertJsonPath('data.id',$u->id);
    }
    public function testLoginAloneDoesNotAuthorizeCreationAndExpiredConfirmationIsLocked(): void
    {
        $u=$this->actor(false);$this->browser('POST','/api/v1/auth/password',$this->credentials())->assertStatus(423);$this->oauth('confirmation');
        Date::setTestNow(Date::now()->addMinutes(15));try{$this->browser('POST','/api/v1/auth/password',$this->credentials())->assertStatus(423);}finally{Date::setTestNow();}
        self::assertNull($u->fresh()->password);
    }
    public function testUnverifiedSocialAccountCannotCreatePassword(): void
    {
        $u=$this->actor(verified:false);$this->browser('POST','/api/v1/auth/password',$this->credentials())->assertStatus(409);self::assertNull($u->fresh()->password);
    }
    public function testCsrfAndAllowlistProtectCredentialCreation(): void
    {
        $u=$this->actor();$data=$this->credentials();$this->browser('POST','/api/v1/auth/password',$data,csrf:false)->assertStatus(419);
        foreach(['user_id','method_id','confirmed_at','current_password']as$field){$this->browser('POST','/api/v1/auth/password',$data+[$field=>'forged'])->assertUnprocessable();}
        $this->browser('POST','/api/v1/auth/password?user_id=2',$data)->assertBadRequest();
        $this->browser('POST','/api/v1/auth/password',['password'=>'short','password_confirmation'=>'short'])->assertUnprocessable();
        $this->browser('POST','/api/v1/auth/password',['password'=>$data['password'],'password_confirmation'=>'mismatch'])->assertUnprocessable();self::assertNull($u->fresh()->password);
    }
    public function testCreationBudgetIncludesRejectedRequests(): void
    {
        $u=$this->actor();for($i=0;$i<10;$i++){$this->browser('POST','/api/v1/auth/password',[])->assertUnprocessable();}$this->browser('POST','/api/v1/auth/password',$this->credentials())->assertStatus(429);self::assertNull($u->fresh()->password);
    }
    public function testLocalConfirmationCannotBeUsedToOverwriteExistingCredentials(): void
    {
        $p=bin2hex(random_bytes(24));$u=User::factory()->create(['password'=>$p]);$before=$u->password;$this->bootstrapBrowser();$this->browser('POST','/api/v1/auth/login',['email'=>$u->email,'password'=>$p])->assertNoContent();
        $this->browser('POST','/api/v1/auth/password',$this->credentials())->assertUnauthorized();self::assertTrue(hash_equals($before,$u->fresh()->password));
    }
}
