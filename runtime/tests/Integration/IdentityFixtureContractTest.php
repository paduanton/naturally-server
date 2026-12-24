<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Domain\Username;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\DisplayName;
use App\Modules\Identity\Domain\NewPassword;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class IdentityFixtureContractTest extends BrowserTestCase
{
    public function testDefaultFactoryIdentityHasAReachablePublicProfile():void
    {
        $user=User::factory()->create();
        $this->browser('GET','/api/v1/users/'.$user->username)->assertOk()->assertExactJson(['data'=>['id'=>$user->id,'name'=>$user->name,'username'=>$user->username]]);
    }
    public function testMinimalRelationalFixtureHasAReachablePublicProfile():void
    {
        $user=User::findOrFail($this->createUserId());
        $this->browser('GET','/api/v1/users/'.$user->username)->assertOk()->assertJsonPath('data.id',$user->id);
    }
    public function testGeneratedFieldsRespectDomainValuesAndPasswordsRemainGeneratedAndHashed():void
    {
        $first=User::factory()->definition();$second=User::factory()->definition();
        foreach([$first,$second]as$data){
            self::assertSame($data['username'],Username::fromString($data['username'])->value);
            self::assertSame($data['email'],EmailAddress::fromString($data['email'])->value);
            self::assertSame($data['name'],DisplayName::fromString($data['name'])->value);
            self::assertTrue(hash_equals($data['password'],NewPassword::fromString($data['password'])->reveal()));
        }
        self::assertFalse(hash_equals($first['password'],$second['password']));
        $user=User::factory()->create($first);
        self::assertTrue(Hash::check($first['password'],$user->password));
        self::assertFalse(hash_equals($first['password'],$user->password));
        $social=User::factory()->socialOnly()->verified()->create();
        self::assertNull($social->password);self::assertTrue($social->hasVerifiedEmail());
        self::assertSame($social->username,Username::fromString($social->username)->value);
    }
    public function testGeneratedLocalIdentityCanAuthenticateByItsUsername():void
    {
        $data=User::factory()->definition();
        $user=User::factory()->create($data);
        $this->bootstrapBrowser();
        $this->browser('POST','/api/v1/auth/login',['login'=>$user->username,'password'=>$data['password']])->assertNoContent();
        $this->browser('GET','/api/v1/auth/me')->assertOk()->assertJsonPath('data.id',$user->id);
    }
}
