<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class DirectoryEndpointTest extends BrowserTestCase
{
    private function login(): User
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['username'=>'aaaa.actor','password'=>$password]);
        $this->bootstrapBrowser();
        $this->browser('POST','/api/v1/auth/login',['email'=>$user->email,'password'=>$password])->assertNoContent();
        return $user;
    }
    public function testDirectoryRequiresASessionAndReturnsBoundedPublicRows(): void
    {
        $this->browser('GET','/api/v1/users')->assertUnauthorized();
        $actor = $this->login();
        $second = User::factory()->create(['username'=>'bravo.user']);
        $third = User::factory()->create(['username'=>'charlie.user']);
        User::factory()->create(['username'=>'aaaa.deleted'])->delete();
        $first = $this->browser('GET','/api/v1/users?per_page=2')->assertOk()->assertHeader('Cache-Control','no-store, private');
        $first->assertExactJson(['data'=>[['id'=>$actor->id,'name'=>$actor->name,'username'=>$actor->username],['id'=>$second->id,'name'=>$second->name,'username'=>$second->username]],'meta'=>['page'=>1,'per_page'=>2,'has_more'=>true]]);
        $this->browser('GET','/api/v1/users?page=2&per_page=2')->assertOk()->assertExactJson(['data'=>[['id'=>$third->id,'name'=>$third->name,'username'=>$third->username]],'meta'=>['page'=>2,'per_page'=>2,'has_more'=>false]]);
        $this->browser('GET','/api/v1/users?page=3&per_page=2')->assertOk()->assertJsonPath('data',[])->assertJsonPath('meta.has_more',false);
    }
    public function testInvalidPaginationAndSqlOrderAreRejectedWithoutEcho(): void
    {
        $this->login();
        foreach (['page=0','page=10001','per_page=101','per_page=0','sort=email','sort=id%20desc','page[]=1'] as $query) {
            $response = $this->browser('GET','/api/v1/users?'.$query)->assertUnprocessable()->assertJsonPath('code','validation_failed');
            self::assertStringNotContainsString('select ',$response->getContent());
        }
    }

    public function testSearchUsesThePublicProjectionAndKeepsEmptyResultsSuccessful(): void
    {
        $this->login();
        $user = User::factory()->create(['name'=>'Searchable Person','username'=>'search.user','email'=>'private-needle@example.test']);
        $response = $this->browser('GET','/api/v1/users?q=SEARCH')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$user->id);
        self::assertSame(['id','name','username'],array_keys($response->json('data.0')));
        $this->browser('GET','/api/v1/users?q=private-needle')->assertOk()->assertJsonPath('data',[]);
        $this->browser('GET','/api/v1/users?q='.str_repeat('x',101))->assertUnprocessable();
        $this->browser('GET','/api/v1/users?q[]=search')->assertUnprocessable();
    }

}
