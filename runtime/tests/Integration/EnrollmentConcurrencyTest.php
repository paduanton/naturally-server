<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Process;
use Tests\Support\DatabaseTestCase;

#[CoversNothing]
final class EnrollmentConcurrencyTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';
    private array $contexts = [];
    private array $proofInputs = [];
    private function context(): array {
        $c = new OAuthContext(bin2hex(random_bytes(20)), null);
        $subject = bin2hex(random_bytes(12)); $issued = time(); $p = new SocialRegistrationProof('facebook', $subject, null, false, $issued); $this->proofInputs[$c->sessionId()] = [$subject, $issued];
        $this->contexts[] = [$c, $p]; return [$c, $p];
    }
    protected function tearDown(): void { try { foreach ($this->contexts as [$c, $p]) { $this->app->make(EnrollmentChallenges::class)->forget($c, $p); } } finally { parent::tearDown(); } }
    private function race(OAuthContext $context, SocialRegistrationProof $proof, array $inputs): int
    {
        $dir = '/run/runtime/enrollment-race-'.bin2hex(random_bytes(8)); mkdir($dir, 0700); $workers = [];
        try {
            foreach ($inputs as $i => $input) {
                $file = $dir.'/'.$i.'.json';
                file_put_contents($file, json_encode($input + ['session' => $context->sessionId(), 'subject' => $this->proofInputs[$context->sessionId()][0], 'issued_at' => $this->proofInputs[$context->sessionId()][1], 'prefix' => $this->database->connection()->getTablePrefix(), 'barrier' => $dir.'/ready'], JSON_THROW_ON_ERROR)); chmod($file, 0600);
                $worker = new Process(['php', dirname(__DIR__).'/Support/enrollment-concurrency-worker.php', $file], dirname(__DIR__, 2), timeout: 25); $worker->start(); $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                while (!str_contains($worker->getOutput(), 'WAITING') && $worker->isRunning()) { $worker->checkTimeout(); usleep(10000); }
                self::assertTrue(str_contains($worker->getOutput(), 'WAITING'), 'Worker did not reach the barrier.');
            }
            file_put_contents($dir.'/ready', '1'); chmod($dir.'/ready', 0600); $accepted = 0;
            foreach ($workers as $worker) { $worker->wait(); self::assertTrue($worker->isSuccessful(), 'Enrollment worker failed.'); if (str_contains($worker->getOutput(), 'ACCEPTED')) { $accepted++; } }
            return $accepted;
        } finally {
            foreach ($workers as $worker) { if ($worker->isRunning()) { $worker->stop(); } }
            foreach (array_keys($inputs) as $i) { $file = $dir.'/'.$i.'.json'; if (is_file($file)) { unlink($file); } }
            if (is_file($dir.'/ready')) { unlink($dir.'/ready'); } rmdir($dir);
        }
    }
    public function testOnlyOneProcessCanConsumeTheSameMailboxToken(): void {
        [$c,$p]=$this->context();$t=EnrollmentToken::fromString(bin2hex(random_bytes(32)));$this->app->make(EnrollmentChallenges::class)->issue($c,$p->verifyMailbox(EmailAddress::fromString('person@example.test'),time()),$t);
        $input=['action'=>'consume','token'=>$t->reveal()];self::assertSame(1,$this->race($c,$p,[$input,$input]));self::assertSame(0,User::count());
    }
    public function testConcurrentMailboxRegistrationsHaveOneAccountAndOneOwnedMethod():void {
        [$c,$p]=$this->context();$store=$this->app->make(EnrollmentChallenges::class);$t=EnrollmentToken::fromString(bin2hex(random_bytes(32)));$store->issue($c,$p->verifyMailbox(EmailAddress::fromString('person@example.test'),time()),$t);$grant=$store->consume($c,$p,$t);
        $input=['action'=>'register','email'=>'person@example.test','grant'=>$grant->reference()->reveal()];self::assertSame(1,$this->race($c,$p,[$input+['username'=>'mailbox_one'],$input+['username'=>'mailbox_two']]));
        self::assertSame(1,User::count());self::assertSame(1,SocialAccount::count());self::assertSame(User::firstOrFail()->id,SocialAccount::firstOrFail()->user_id);
    }
    public function testConcurrentReissuesLeaveExactlyOneUsableToken():void {
        [$c,$p]=$this->context();$a=EnrollmentToken::fromString(bin2hex(random_bytes(32)));$b=EnrollmentToken::fromString(bin2hex(random_bytes(32)));
        self::assertSame(2,$this->race($c,$p,[['action'=>'issue','email'=>'one@example.test','token'=>$a->reveal()],['action'=>'issue','email'=>'two@example.test','token'=>$b->reveal()]]));$accepted=0;
        foreach([$a,$b]as$t){try{$this->app->make(EnrollmentChallenges::class)->consume($c,$p,$t);$accepted++;}catch(OAuthDenied){}}self::assertSame(1,$accepted);
    }
    public function testCancellationWinsFinalStateRegardlessOfConsumeOrdering():void {
        [$c,$p]=$this->context();$t=EnrollmentToken::fromString(bin2hex(random_bytes(32)));$this->app->make(EnrollmentChallenges::class)->issue($c,$p->verifyMailbox(EmailAddress::fromString('person@example.test'),time()),$t);
        self::assertContains($this->race($c,$p,[['action'=>'consume','token'=>$t->reveal()],['action'=>'cancel']]),[1,2]);
        $this->expectException(OAuthDenied::class); $this->app->make(EnrollmentChallenges::class)->consume($c,$p,$t);
    }
}
