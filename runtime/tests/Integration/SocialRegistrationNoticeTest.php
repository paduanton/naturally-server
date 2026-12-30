<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\RegisterSocialAccount;
use App\Modules\Identity\Application\SocialRegistrationInput;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Application\RegistrationConflict;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\AccountNoticeTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SocialRegistrationNoticeTest extends AccountNoticeTestCase
{
    private function register(): \App\Modules\Identity\Application\SocialSignInData
    {
        return $this->app->make(RegisterSocialAccount::class)->handle(new SocialRegistrationInput('New Person','social_new','new@example.test',new SocialRegistrationProof('google','new-subject','new@example.test',true,now()->getTimestamp())));
    }
    public function testWelcomeWaitsUntilTheAccountAndMethodBothCommit(): void
    {
        DB::beginTransaction();try{$result=$this->register();Mail::assertNothingSent();DB::commit();}finally{while(DB::transactionLevel()>0){DB::rollBack();}}
        self::assertSame($result->actorId,SocialAccount::findOrFail($result->methodId)->user_id);
        self::assertNull(User::findOrFail($result->actorId)->password);
        $this->assertOnlyNotice(AccountNoticeKind::Welcome,'new@example.test');
    }
    public function testRollbackAndProviderConflictLeaveNoOrphanOrWelcome(): void
    {
        DB::beginTransaction();try{$this->register();Mail::assertNothingSent();}finally{DB::rollBack();}
        self::assertSame(0,User::count());Mail::assertNothingSent();
        [$owner]=$this->actor(false);
        SocialAccount::factory()->create(['user_id'=>$owner->id,'provider'=>'google','provider_user_id'=>'new-subject']);
        try{$this->register();self::fail('Provider identity duplicated.');}catch(RegistrationConflict){}
        self::assertSame(1,User::count());self::assertSame(1,SocialAccount::count());Mail::assertNothingSent();
    }
}
