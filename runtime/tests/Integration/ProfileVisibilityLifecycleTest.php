<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\RestorationTokenRepository;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class ProfileVisibilityLifecycleTest extends BrowserTestCase
{
    public function testRenameDeletionAndRestorationAreVisibleOnTheNextRead(): void
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['username'=>'original.user','password'=>$password,'birthday'=>'1990-02-15']);
        $this->browser('GET','/api/v1/users/original.user')->assertOk()->assertJsonPath('data.id',$user->id);
        $this->bootstrapBrowser();
        $this->browser('POST','/api/v1/auth/login',['email'=>$user->email,'password'=>$password])->assertNoContent();
        $this->browser('PATCH','/api/v1/users/me',['username'=>'renamed.user','name'=>'Renamed Person'])->assertNoContent();
        $this->browser('GET','/api/v1/users/original.user')->assertNotFound();
        $this->browser('GET','/api/v1/users/renamed.user')->assertOk()->assertExactJson(['data'=>['id'=>$user->id,'name'=>'Renamed Person','username'=>'renamed.user']]);
        $this->browser('GET','/api/v1/users?q=renamed')->assertOk()->assertJsonCount(1,'data');
        $this->browser('DELETE','/api/v1/users/me')->assertNoContent();
        $this->browser('GET','/api/v1/users/renamed.user')->assertNotFound();
        $this->browserCookies=[];
        $this->bootstrapBrowser();
        $deleted = User::withTrashed()->findOrFail($user->id);
        $token = $this->app->make(RestorationTokenRepository::class)->create($deleted);
        $next = bin2hex(random_bytes(24));
        $this->browser('POST','/api/v1/auth/account/restore',['email'=>$user->email,'token'=>$token,'password'=>$next,'password_confirmation'=>$next])->assertNoContent();
        $this->browser('GET','/api/v1/users/renamed.user')->assertOk()->assertExactJson(['data'=>['id'=>$user->id,'name'=>'Renamed Person','username'=>'renamed.user']]);
        $this->browser('GET','/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(1,User::withTrashed()->count());
    }
    public function testPublicHeadAndReadDoNotAllocateAuthenticatedOrGuestSessions(): void
    {
        User::factory()->create(['username'=>'public.user']);
        $this->browser('HEAD','/api/v1/users/public.user')->assertOk()->assertContent('')->assertHeader('Cache-Control','no-store, private');
        $this->browser('GET','/api/v1/users/public.user')->assertOk();
        self::assertSame(0,DB::table('sessions')->count());
        self::assertSame([],$this->browserCookies);
    }
}
