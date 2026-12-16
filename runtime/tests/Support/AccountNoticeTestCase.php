<?php
declare(strict_types=1);
namespace Tests\Support;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Infrastructure\AccountNoticeMail;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
abstract class AccountNoticeTestCase extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE='Identity';
    protected function setUp(): void { parent::setUp(); Mail::fake(); }
    protected function actor(bool $local=true): array
    {
        $user=User::factory()->create(['password'=>$local?bin2hex(random_bytes(24)):null,'email_verified_at'=>now()]);
        $sid=bin2hex(random_bytes(20));
        DB::table('sessions')->insert(['id'=>$sid,'user_id'=>$user->id,'payload'=>'','last_activity'=>time()]);
        return [$user,$sid];
    }
    protected function assertOnlyNotice(AccountNoticeKind $kind,string $email): void
    {
        Mail::assertSentCount(1);
        Mail::assertSent(AccountNoticeMail::class,fn($mail)=>$mail->kind===$kind&&$mail->hasTo($email));
    }
}
