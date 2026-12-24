<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\BrowseAccounts;
use App\Modules\Identity\Application\DirectoryInput;
use App\Modules\Identity\Application\DirectoryPage;
use App\Modules\Identity\Application\PublicAccountReader;
use App\Modules\Identity\Application\PublicProfileData;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Domain\DirectoryWindow;
use App\Modules\Identity\Domain\DirectorySearch;
use App\Modules\Identity\Domain\Username;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class DirectoryAuthorizationTest extends BrowserTestCase
{
    #[DataProvider('invalidSessions')]
    public function testOtherCallersCannotBrowseWithForeignRevokedIdleOrDeletedSessions(string $scenario):void
    {
        $user=User::factory()->create();$other=User::factory()->create();$sid=bin2hex(random_bytes(20));
        DB::table('sessions')->insert(['id'=>$sid,'user_id'=>$user->id,'payload'=>'','last_activity'=>time()]);
        $actor=new SessionActor($user->id,$sid);
        if($scenario==='foreign'){$actor=new SessionActor($other->id,$sid);}
        if($scenario==='revoked'){DB::table('sessions')->where('id',$sid)->delete();}
        if($scenario==='idle'){DB::table('sessions')->where('id',$sid)->update(['last_activity'=>time()-7201]);}
        if($scenario==='deleted'){$user->delete();}
        $this->expectException(InactiveSession::class);
        $this->app->make(BrowseAccounts::class)->handle(new DirectoryInput(),$actor);
    }
    public static function invalidSessions():array{return [['foreign'],['revoked'],['idle'],['deleted']];}
    public function testRevocationBetweenHttpAuthenticationAndQueryReturns401WithoutRestoringTheSession():void
    {
        $password=bin2hex(random_bytes(24));$user=User::factory()->create(['password'=>$password]);
        $this->bootstrapBrowser();$this->browser('POST','/api/v1/auth/login',['email'=>$user->email,'password'=>$password])->assertNoContent();
        $sid=$this->app->make('session')->driver()->getId();$real=$this->app->make(PublicAccountReader::class);
        $this->app->instance(PublicAccountReader::class,new class($real,$sid) implements PublicAccountReader {
            public function __construct(private PublicAccountReader $real,private string $sid){}
            public function profile(Username $username):?PublicProfileData{return $this->real->profile($username);}
            public function page(DirectoryWindow $window,DirectorySearch $search,?SessionActor $actor=null):DirectoryPage{
                DB::table('sessions')->where('id',$this->sid)->delete();
                return $this->real->page($window,$search,$actor);
            }
        });
        $response=$this->browser('GET','/api/v1/users')->assertUnauthorized()->assertJsonPath('code','unauthenticated');
        self::assertArrayNotHasKey('data',$response->json());
        self::assertSame(0,DB::table('sessions')->where('user_id',$user->id)->count());
    }
}
