<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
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
final class BrowserSocialRestorationTest extends BrowserTestCase
{
    private FakeOAuthProvider $provider;
    private const string PATH='/api/v1/auth/social/facebook/restoration';
    protected function setUp():void {parent::setUp();$this->provider=new FakeOAuthProvider();$this->provider->identity=SocialIdentity::fromProvider(SocialProvider::Facebook,bin2hex(random_bytes(16)),null,false);$this->app->instance(OAuthProvider::class,$this->provider);}
    protected function tearDown():void {try{foreach($this->provider->authorizations as$a){Redis::connection('cache')->del('identity:oauth:'.hash_hmac('sha256',$a->state(),config('app.key')));}}finally{parent::tearDown();}}
    private function account(bool $local=false):User {
        $u=User::factory()->socialOnly()->verified()->create($local?['password'=>bin2hex(random_bytes(24))]:[]);SocialAccount::factory()->create(['user_id'=>$u->id,'provider'=>'facebook','provider_user_id'=>$this->provider->identity->subject()]);$u->delete();return $u;
    }
    private function start(string $path=self::PATH):string {$r=$this->browser('POST',$path)->assertOk();parse_str(parse_url($r->json('data.authorization_url'),PHP_URL_QUERY),$q);return $q['state'];}
    private function oauthCallback(string $state):\Illuminate\Testing\TestResponse {return $this->browser('GET','/api/v1/auth/social/facebook/callback?'.http_build_query(['state'=>$state,'code'=>bin2hex(random_bytes(16))]));}
    public function testExplicitRestorationCreatesOnlyFreshNativeSessionAndReplayIsDenied():void {
        $u=$this->account();$db=$this->database->connection();$oldSid=bin2hex(random_bytes(20));$db->table('sessions')->insert(['id'=>$oldSid,'user_id'=>$u->id,'payload'=>'','last_activity'=>time()]);
        $this->bootstrapBrowser();$guest=$this->browserCookies;$sid=$this->app->make('session')->driver()->getId();$state=$this->start();
        $this->oauthCallback($state)->assertRedirect('/auth/complete')->assertHeader('Referrer-Policy','no-referrer');self::assertNotSame($sid,$this->app->make('session')->driver()->getId());
        self::assertFalse($u->fresh()->trashed());self::assertNull($u->fresh()->password);self::assertSame(0,$db->table('sessions')->where('id',$oldSid)->count());self::assertSame(1,$db->table('sessions')->where('user_id',$u->id)->count());
        $this->browser('GET','/api/v1/auth/me')->assertOk()->assertJsonPath('data.id',$u->id);$this->oauthCallback($state)->assertUnauthorized();self::assertSame(1,$this->provider->exchanges);
        $current=$this->browserCookies;$this->browserCookies=$guest;$this->browser('GET','/api/v1/auth/me')->assertUnauthorized();$this->browserCookies=$current;
        $this->browser('DELETE','/api/v1/users/me')->assertStatus(423);
    }
    public function testOrdinaryLoginNeverRestoresDeletedAccountOrOffersImpossibleRegistration():void {
        $u=$this->account();$this->bootstrapBrowser();$this->oauthCallback($this->start('/api/v1/auth/social/facebook/authorization'))->assertStatus(409);
        self::assertTrue($u->fresh()->trashed());$this->browser('GET','/api/v1/auth/social/registration')->assertUnauthorized();$this->browser('GET','/api/v1/auth/me')->assertUnauthorized();self::assertSame(1,User::withTrashed()->count());
    }
    public function testLocalPasswordAccountUsesMailRestorationAndUnknownIdentityNeverCreatesAccount():void {
        $u=$this->account(true);$before=$u->password;$this->bootstrapBrowser();$this->oauthCallback($this->start())->assertStatus(409);self::assertTrue($u->fresh()->trashed());self::assertSame($before,$u->fresh()->password);
        $this->provider->identity=SocialIdentity::fromProvider(SocialProvider::Facebook,'unknown',$u->email,false);$this->oauthCallback($this->start())->assertUnauthorized();self::assertSame(1,User::withTrashed()->count());
    }
    public function testRestorationStartRequiresCsrfEmptyJsonAndGuestContext():void {
        $u=$this->account();$this->bootstrapBrowser();$this->browser('POST',self::PATH,csrf:false)->assertStatus(419);$this->browser('POST',self::PATH,['user_id'=>$u->id])->assertUnprocessable();$this->browser('POST',self::PATH.'?force=1')->assertBadRequest();
        $this->oauthCallback($this->start())->assertStatus(303);$this->browser('POST',self::PATH)->assertStatus(409);self::assertSame(1,$this->provider->exchanges);
    }
    public function testCancellationAndProviderOutageNeverRestoreAccount():void {
        $u=$this->account();$this->bootstrapBrowser();$state=$this->start();
        $this->browser('GET','/api/v1/auth/social/facebook/callback?'.http_build_query(['state'=>$state,'error'=>'access_denied']))->assertUnauthorized();self::assertSame(0,$this->provider->exchanges);self::assertTrue($u->fresh()->trashed());
        $state=$this->start();$this->provider->unavailable=true;$this->oauthCallback($state)->assertStatus(503);self::assertTrue($u->fresh()->trashed());$this->provider->unavailable=false;$this->oauthCallback($state)->assertUnauthorized();
    }
}
