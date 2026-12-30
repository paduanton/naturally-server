<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\RestoreSocialAccount;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SocialRestorationTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';
    private function account(bool $deleted=true, bool $local=false): array
    {
        $u=User::factory()->socialOnly()->verified()->create($local?['password'=>bin2hex(random_bytes(24))]:[]);
        $subject=bin2hex(random_bytes(16));$m=SocialAccount::factory()->create(['user_id'=>$u->id,'provider'=>'facebook','provider_user_id'=>$subject]);if($deleted){$u->delete();}
        return [$u,$m,SocialIdentity::fromProvider(SocialProvider::Facebook,$subject,'untrusted@example.test',false)];
    }
    public function testRestoresOnlyOwnedPasswordlessAccountAndRevokesOldProofs(): void
    {
        [$u,$m,$identity]=$this->account();$db=$this->database->connection();
        $db->table('sessions')->insert(['id'=>bin2hex(random_bytes(20)),'user_id'=>$u->id,'payload'=>'','last_activity'=>time()]);
        foreach(['account_restoration_tokens','password_reset_tokens']as$t){$db->table($t)->insert(['email'=>$u->email,'token'=>hash('sha256',random_bytes(32)),'created_at'=>Date::now()]);}
        $result=$this->app->make(RestoreSocialAccount::class)->handle($identity);
        self::assertSame($u->id,$result->actorId);self::assertSame($m->id,$result->methodId);self::assertFalse($u->fresh()->trashed());self::assertNull($u->fresh()->password);self::assertNotNull($u->fresh()->email_verified_at);
        self::assertSame(0,$db->table('sessions')->where('user_id',$u->id)->count());
        foreach(['account_restoration_tokens','password_reset_tokens']as$t){self::assertSame(0,$db->table($t)->where('email',$u->email)->count());}
        self::assertSame(1,User::withTrashed()->count());self::assertSame(1,SocialAccount::count());
    }
    public function testActiveAndLocalPasswordAccountsCannotUseSocialRestoration(): void
    {
        foreach([[false,false],[true,true]]as[$deleted,$local]){[$u,$m,$identity]=$this->account($deleted,$local);$before=$u->password;try{$this->app->make(RestoreSocialAccount::class)->handle($identity);self::fail('Invalid restoration accepted.');}catch(\DomainException){self::assertSame($deleted,$u->fresh()->trashed());self::assertSame($before,$u->fresh()->password);}}
    }
    public function testUnknownRemovedOrWrongProviderIdentityNeverRestoresByEmail(): void
    {
        [$u,$m,$identity]=$this->account();
        $proofs=[SocialIdentity::fromProvider(SocialProvider::Facebook,'unknown',$u->email,false),SocialIdentity::fromProvider(SocialProvider::Google,$identity->subject(),$u->email,true),$identity];
        foreach($proofs as$i=>$proof){if($i===2){$m->delete();}try{$this->app->make(RestoreSocialAccount::class)->handle($proof);self::fail('Unowned identity accepted.');}catch(OAuthDenied){self::assertTrue($u->fresh()->trashed());}}
        self::assertSame(1,User::withTrashed()->count());
    }
    public function testOuterRollbackPreservesDeletedAccountAndSessions(): void
    {
        [$u,$m,$identity]=$this->account();$db=$this->database->connection();$sid=bin2hex(random_bytes(20));$db->table('sessions')->insert(['id'=>$sid,'user_id'=>$u->id,'payload'=>'','last_activity'=>time()]);
        $db->beginTransaction();try{$this->app->make(RestoreSocialAccount::class)->handle($identity);self::assertFalse($u->fresh()->trashed());}finally{$db->rollBack();}
        self::assertTrue($u->fresh()->trashed());self::assertSame(1,$db->table('sessions')->where('id',$sid)->count());self::assertNotNull($m->fresh());
    }
}
