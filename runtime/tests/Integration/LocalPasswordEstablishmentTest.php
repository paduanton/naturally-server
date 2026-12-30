<?php
declare(strict_types=1);
namespace Tests\Integration;

use App\Modules\Identity\Application\EstablishLocalPassword;
use App\Modules\Identity\Application\SocialCredentialProof;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class LocalPasswordEstablishmentTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';
    private function account(array $attributes = []): array
    {
        $user = User::factory()->socialOnly()->create($attributes + ['email_verified_at'=>Date::now()]);
        $method = SocialAccount::factory()->create(['user_id' => $user->id]);
        $sid = bin2hex(random_bytes(20));
        $this->database->connection()->table('sessions')->insert(['id'=>$sid,'user_id'=>$user->id,'payload'=>'','last_activity'=>Date::now()->getTimestamp()]);
        return [$user,$method,new SessionActor($user->id,$sid)];
    }
    private function establish(SessionActor $actor, int $method, ?int $confirmed = null, ?string $password = null): void
    {
        $this->app->make(EstablishLocalPassword::class)->handle(new SocialCredentialProof($actor,$method,$confirmed ?? Date::now()->getTimestamp()),$password ?? bin2hex(random_bytes(24)));
    }
    public function testVerifiedSocialAccountReceivesHashAndAllSessionsAndRecoveryProofsAreRevoked(): void
    {
        [$user,$method,$actor]=$this->account();$db=$this->database->connection();
        $db->table('sessions')->insert(['id'=>bin2hex(random_bytes(20)),'user_id'=>$user->id,'payload'=>'','last_activity'=>time()]);
        foreach(['password_reset_tokens','account_restoration_tokens']as$table){$db->table($table)->insert(['email'=>$user->email,'token'=>hash('sha256',random_bytes(32)),'created_at'=>Date::now()]);}
        $password=bin2hex(random_bytes(24));$this->establish($actor,$method->id,password:$password);
        self::assertTrue(Hash::check($password,$user->fresh()->password));self::assertSame('argon2id',password_get_info($user->fresh()->password)['algoName']);
        self::assertSame(0,$db->table('sessions')->where('user_id',$user->id)->count());
        foreach(['password_reset_tokens','account_restoration_tokens']as$table){self::assertSame(0,$db->table($table)->where('email',$user->email)->count());}
        self::assertSame(1,SocialAccount::where('user_id',$user->id)->count());
    }
    public function testExistingLocalPasswordIsNeverOverwritten(): void
    {
        [$user,$method,$actor]=$this->account(['password'=>bin2hex(random_bytes(24))]);$before=$user->password;
        try{$this->establish($actor,$method->id);self::fail('Existing credential overwritten.');}catch(\DomainException){self::assertTrue(hash_equals($before,$user->fresh()->password));}
    }
    public function testUnverifiedMailboxCannotEstablishLocalCredentials(): void
    {
        [$user,$method,$actor]=$this->account(['email_verified_at'=>null]);
        try{$this->establish($actor,$method->id);self::fail('Unverified mailbox accepted.');}catch(\DomainException){self::assertNull($user->fresh()->password);}
    }
    public function testForeignOrRemovedSocialMethodCannotAuthorizeTheChange(): void
    {
        [$user,$method,$actor]=$this->account();$foreign=SocialAccount::factory()->create(['user_id'=>User::factory()->create()->id]);
        foreach([$foreign->id,$method->id]as$id){if($id===$method->id){$method->delete();}try{$this->establish($actor,$id);self::fail('Unowned proof accepted.');}catch(OAuthDenied){self::assertNull($user->fresh()->password);}}
    }
    public function testExpiredFutureAndMissingConfirmationAreDeniedByApplication(): void
    {
        $now = Date::now();
        Date::setTestNow($now);

        try {
            [$user, $method, $actor] = $this->account();
            $timestamp = $now->getTimestamp();

            foreach ([null, $timestamp - 900, $timestamp + 1] as $confirmedAt) {
                try {
                    $this->app->make(EstablishLocalPassword::class)->handle(
                        new SocialCredentialProof($actor, $method->id, $confirmedAt),
                        bin2hex(random_bytes(24)),
                    );
                    self::fail('Invalid confirmation accepted.');
                } catch (OAuthDenied) {
                    self::assertNull($user->fresh()->password);
                }
            }
        } finally {
            Date::setTestNow();
        }
    }
    public function testRevokedAndForeignSessionsAreDenied(): void
    {
        [$user,$method,$actor]=$this->account();$other=User::factory()->create();
        try{$this->establish(new SessionActor($other->id,$actor->sessionId()),$method->id);self::fail('Foreign session accepted.');}catch(InactiveSession){self::assertNull($user->fresh()->password);}
        $this->database->connection()->table('sessions')->where('id',$actor->sessionId())->delete();
        try{$this->establish($actor,$method->id);self::fail('Revoked session accepted.');}catch(InactiveSession){self::assertNull($user->fresh()->password);}
    }
    public function testWeakPasswordIsRejectedAndOuterRollbackRestoresCredentialAndSessions(): void
    {
        [$user,$method,$actor]=$this->account();
        try{$this->establish($actor,$method->id,password:'short');self::fail('Weak credential accepted.');}catch(\InvalidArgumentException){self::assertNull($user->fresh()->password);}
        $db=$this->database->connection();$db->beginTransaction();
        try{$this->establish($actor,$method->id);self::assertNotNull($user->fresh()->password);}finally{$db->rollBack();}
        self::assertNull($user->fresh()->password);self::assertSame(1,$db->table('sessions')->where('user_id',$user->id)->count());
    }
}
