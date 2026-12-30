<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class PublicProfileEndpointTest extends BrowserTestCase
{
    public function testAnonymousProfileIsAnExplicitProjectionWithoutStartingASession(): void
    {
        $user = User::factory()->create(['username'=>'public.user','birthday'=>'1990-02-15']);
        $response = $this->browser('GET','/api/v1/users/PUBLIC.User')->assertOk()->assertExactJson(['data'=>['id'=>$user->id,'name'=>$user->name,'username'=>'public.user']]);
        $response->assertHeader('Cache-Control','no-store, private');
        self::assertSame([],$response->headers->getCookies());
        self::assertSame(0,DB::table('sessions')->count());
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/',$response->headers->get('X-Request-ID'));
    }
    public function testDeletedUnknownMalformedAndEmailLookupsHaveSafeNotFoundResponses(): void
    {
        $user = User::factory()->create(['username'=>'deleted.user']); $user->delete();
        foreach (['deleted.user','missing.user','bad..name','person@example.test'] as $username) {
            $this->browser('GET','/api/v1/users/'.rawurlencode($username))->assertNotFound()->assertJsonPath('code','not_found')->assertHeader('Cache-Control','no-store, private');
        }
    }
    public function testPublicProfileStillEnforcesTheBffOriginBoundary(): void
    {
        User::factory()->create(['username'=>'public.user']);
        $this->browser('GET','/api/v1/users/public.user',server:['HTTP_ORIGIN'=>'https://hostile.test'])->assertForbidden();
        $this->browser('GET','/api/v1/users/public.user',server:['HTTP_SEC_FETCH_SITE'=>'cross-site'])->assertForbidden();
        $this->browser('GET','/api/v1/users/public.user',server:['HTTP_HOST'=>'hostile.test'])->assertForbidden();
    }
}
