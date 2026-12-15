<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class DirectoryQueryBoundaryTest extends BrowserTestCase
{
    private function login(): void
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['username'=>'public.user','password'=>$password]);
        $this->bootstrapBrowser();
        $this->browser('POST','/api/v1/auth/login',['email'=>$user->email,'password'=>$password])->assertNoContent();
    }
    public function testAmbiguousUnknownAndNonCanonicalQueriesAreRejected(): void
    {
        $this->login();
        foreach (['page=1&page=2','q=one&%71=two','email=private@example.test','page=01','page=%2B1','per_page=1.0','q%5B%5D=name','q=name%0Aother','q=%FF','q=bad%GG',str_repeat('x',2050)] as $query) {
            $response = $this->browser('GET','/api/v1/users?'.$query)->assertUnprocessable()->assertJsonPath('code','validation_failed');
            self::assertStringNotContainsString('private@example.test',$response->getContent());
        }
        $this->browser('GET','/api/v1/users',data:['q'=>'public'])->assertUnprocessable();
    }
    public function testEmptyAndEncodedValidQueriesAreUnambiguous(): void
    {
        $this->login();
        $this->browser('GET','/api/v1/users?q=')->assertOk()->assertJsonCount(1,'data');
        $this->browser('GET','/api/v1/users?%71=PUBLIC&per_page=100&sort=-username')->assertOk()->assertJsonCount(1,'data');
        $this->browser('GET','/api/v1/users/public.user?email=private@example.test')->assertUnprocessable();
        $this->browser('GET','/api/v1/users/public.user',data:['email'=>'private@example.test'])->assertUnprocessable();
    }

    public function testControlCharacterSearchReturnsAValidationProblem(): void
    {
        $this->login();
        $this->browser('GET','/api/v1/users?q=name%0Aother')->assertUnprocessable()->assertJsonPath('code','validation_failed');
    }


    #[DataProvider('rawInvalidQueries')]
    public function testNormalizationCannotHideInvalidQueryValues(string $query):void
    {
        $this->login();
        $this->browser('GET','/api/v1/users?'.$query)->assertUnprocessable()->assertJsonPath('code','validation_failed');
    }
    public static function rawInvalidQueries():array
    {
        return [['page=+1'],['page=%201%20'],['per_page=%2B1'],['per_page=01'],['per_page=1%20'],['q=%0Aname'],['q=name%0A'],['q=%09name'],['q='.str_repeat('%20',101)]];
    }
    public function testEncodedCanonicalValuesAndOrdinarySearchWhitespaceRemainValid():void
    {
        $this->login();
        $this->browser('GET','/api/v1/users?page=%31&per_page=2&q=%20PUBLIC%20')->assertOk()->assertJsonCount(1,'data');
        $this->browser('GET','/api/v1/users?q=%20%20')->assertOk()->assertJsonCount(1,'data');
    }

}
