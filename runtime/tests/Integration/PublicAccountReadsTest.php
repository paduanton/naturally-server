<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\BrowseAccounts;
use App\Modules\Identity\Application\DirectoryInput;
use App\Modules\Identity\Application\ReadPublicProfile;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class PublicAccountReadsTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';
    private \App\Modules\Identity\Application\SessionActor $directoryActor;
    protected function setUp():void
    {
        parent::setUp();
        $user=User::factory()->create(['name'=>'AAA Owner','username'=>'zzzz.owner']);
        $sid=bin2hex(random_bytes(20));
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id'=>$sid,'user_id'=>$user->id,'payload'=>'','last_activity'=>time()]);
        $this->directoryActor=new \App\Modules\Identity\Application\SessionActor($user->id,$sid);
    }
    public function testPublicProfileHasOnlyPublicFieldsAndUsesAnActiveNormalizedUsername(): void
    {
        $user = User::factory()->create(['name'=>'Public Name','username'=>'public.user','birthday'=>'1990-02-15']);
        $read = $this->app->make(ReadPublicProfile::class);
        $data = $read->handle(' PUBLIC.User ');
        self::assertSame(['id'=>$user->id,'name'=>'Public Name','username'=>'public.user'],get_object_vars($data));
        foreach (['missing.user',$user->email,'bad..user'] as $identifier) { self::assertNull($read->handle($identifier)); }
        $user->delete();
        self::assertNull($read->handle('public.user'));
    }
    public function testDirectoryReturnsBoundedPagesStableTiesAndAnEmptyCollection(): void
    {
        $browse = $this->app->make(BrowseAccounts::class);
        $empty = $browse->handle(new DirectoryInput(query:'no matches'),$this->directoryActor);
        self::assertSame([], $empty->items);
        self::assertFalse($empty->hasMore);
        foreach (range(1,23) as $n) { User::factory()->create(['name'=>'Same Name','username'=>'user'.str_pad((string)$n,4,'0',STR_PAD_LEFT)]); }
        User::factory()->create(['username'=>'aaaa.deleted'])->delete();
        $page = $browse->handle(new DirectoryInput(),$this->directoryActor);
        self::assertCount(20,$page->items);
        self::assertTrue($page->hasMore);
        self::assertSame('user0001',$page->items[0]->username);
        $last = $browse->handle(new DirectoryInput(2),$this->directoryActor);
        self::assertCount(4,$last->items);
        self::assertFalse($last->hasMore);
        self::assertSame('user0021',$last->items[0]->username);
        $descending = $browse->handle(new DirectoryInput(1,2,'-name'),$this->directoryActor);
        self::assertSame(['user0023','user0022'],array_column($descending->items,'username'));
        self::assertSame([],$browse->handle(new DirectoryInput(10000,100),$this->directoryActor)->items);
        foreach ($page->items as $item) { self::assertSame(['id','name','username'],array_keys(get_object_vars($item))); }
    }
    public function testInvalidSelectionCannotBecomeAnSqlIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->app->make(BrowseAccounts::class)->handle(new DirectoryInput(1,20,'email'),$this->directoryActor);
    }

    public function testSearchMatchesOnlyPublicFieldsAndTreatsSqlWildcardsLiterally(): void
    {
        $visible = User::factory()->create(['name'=>'José da Silva','username'=>'jose.silva','email'=>'private-needle@example.test']);
        $literal = User::factory()->create(['name'=>'Literal %_!\\ Name','username'=>'literal.user']);
        User::factory()->create(['name'=>'José Deleted','username'=>'jose.deleted'])->delete();
        $browse = $this->app->make(BrowseAccounts::class);
        foreach (['jOsÉ','JOSÉ.SILVA'] as $query) {
            self::assertSame([$visible->id],array_column($browse->handle(new DirectoryInput(query:$query),$this->directoryActor)->items,'id'));
        }
        self::assertSame([$literal->id],array_column($browse->handle(new DirectoryInput(query:'%_!\\'),$this->directoryActor)->items,'id'));
        self::assertSame([],$browse->handle(new DirectoryInput(query:'private-needle'),$this->directoryActor)->items);
        self::assertSame([],$browse->handle(new DirectoryInput(query:"' OR 1=1 --"),$this->directoryActor)->items);
        self::assertSame([],$browse->handle(new DirectoryInput(query:'jose.deleted'),$this->directoryActor)->items);
    }

}
