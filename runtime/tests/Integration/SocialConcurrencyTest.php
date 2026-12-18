<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthStateStore;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Process;
use Tests\Support\DatabaseTestCase;
#[CoversNothing]
final class SocialConcurrencyTest extends DatabaseTestCase
{
 protected const ?string SCHEMA_MODULE='Identity';
 private function race(array $inputs):void {
  $directory='/run/runtime/social-race-'.bin2hex(random_bytes(8));mkdir($directory,0700);$workers=[];$db=$this->database->connection();
  try{
   foreach($inputs as$i=>$input){$file=$directory.'/'.$i.'.json';file_put_contents($file,json_encode($input+['prefix'=>$db->getTablePrefix(),'barrier'=>$directory.'/ready'],JSON_THROW_ON_ERROR));chmod($file,0600);$process=new Process(['php',dirname(__DIR__).'/Support/social-worker.php',$file],dirname(__DIR__,2),timeout:25);$process->start();$workers[]=$process;}
   foreach($workers as$worker){while(!str_contains($worker->getOutput(),'WAITING')&&$worker->isRunning()){$worker->checkTimeout();usleep(10000);}self::assertTrue(str_contains($worker->getOutput(),'WAITING'),'Worker did not reach transaction barrier.');}
   file_put_contents($directory.'/ready','1');chmod($directory.'/ready',0600);$accepted=0;$delivered=0;
   foreach($workers as$worker){$worker->wait();self::assertTrue($worker->isSuccessful(),'Social worker failed.');self::assertSame(1,preg_match('/^NOTICES ([0-9]+)$/m',$worker->getOutput(),$metric),'Worker notice metric missing.');$delivered+=(int)$metric[1];if(str_contains($worker->getOutput(),'ACCEPTED')){$accepted++;}}self::assertSame(1,$accepted);self::assertSame(in_array($inputs[0]['action'],['register','restore','establish'],true)?1:0,$delivered);
  }finally{foreach($workers as$worker){if($worker->isRunning()){$worker->stop();}}foreach(array_keys($inputs)as$i){$file=$directory.'/'.$i.'.json';if(is_file($file)){unlink($file);}}if(is_file($directory.'/ready')){unlink($directory.'/ready');}rmdir($directory);}
 }
 private function actor(bool $local=true):array {$u=User::factory()->create($local?[]:['password'=>null]);$sid=bin2hex(random_bytes(20));$this->database->connection()->table('sessions')->insert(['id'=>$sid,'user_id'=>$u->id,'payload'=>'','last_activity'=>time()]);return[$u,$sid];}
 private function method(User $user,string $provider):SocialAccount {$m=new SocialAccount();$m->forceFill(['user_id'=>$user->id,'provider'=>$provider,'provider_user_id'=>bin2hex(random_bytes(16))])->save();return$m;}
 public function testSameProviderIdentityCannotBeBoundToTwoActors():void {[$a,$sa]=$this->actor();[$b,$sb]=$this->actor();$subject=bin2hex(random_bytes(16));$this->race([['action'=>'link','actor'=>$a->id,'session'=>$sa,'subject'=>$subject],['action'=>'link','actor'=>$b->id,'session'=>$sb,'subject'=>$subject]]);self::assertSame(1,SocialAccount::where('provider_user_id',$subject)->count());}
 public function testConcurrentUnlinksCannotRemoveEveryLoginMethod():void {[$u,$sid]=$this->actor(false);$a=$this->method($u,'google');$b=$this->method($u,'facebook');$this->race([['action'=>'remove','actor'=>$u->id,'session'=>$sid,'method'=>$a->id],['action'=>'remove','actor'=>$u->id,'session'=>$sid,'method'=>$b->id]]);self::assertSame(1,SocialAccount::where('user_id',$u->id)->count());self::assertNotNull($this->database->connection()->table('sessions')->find($sid));}
 public function testConcurrentRegistrationsNeverLeaveAnOrphanAccount():void {$subject=bin2hex(random_bytes(16));$this->race([['action'=>'register','subject'=>$subject,'username'=>'social_one','email'=>'one@example.test'],['action'=>'register','subject'=>$subject,'username'=>'social_two','email'=>'two@example.test']]);self::assertSame(1,User::count());self::assertSame(1,SocialAccount::count());self::assertSame(User::firstOrFail()->id,SocialAccount::firstOrFail()->user_id);}
 public function testConcurrentCallbacksConsumeStateExactlyOnce():void {$state=bin2hex(random_bytes(24));$sid=bin2hex(random_bytes(20));$this->app->make(OAuthStateStore::class)->remember(new OAuthContext($sid,null),SocialProvider::Facebook,OAuthPurpose::Login,$state,null);try{$input=['action'=>'state','session'=>$sid,'state'=>$state];$this->race([$input,$input]);}finally{\Illuminate\Support\Facades\Redis::connection('cache')->del('identity:oauth:'.hash_hmac('sha256',$state,config('app.key')));}}

 public function testConcurrentRestorationsRestoreOneOwnedAccountExactlyOnce():void {
  [$u,$sid]=$this->actor(false);$m=$this->method($u,'google');$u->delete();$input=['action'=>'restore','subject'=>$m->getRawOriginal('provider_user_id')];$this->race([$input,$input]);
  self::assertFalse($u->fresh()->trashed());self::assertNull($u->fresh()->password);self::assertSame(1,User::withTrashed()->count());self::assertSame(1,SocialAccount::count());self::assertSame(0,$this->database->connection()->table('sessions')->where('user_id',$u->id)->count());
 }
 public function testConcurrentLocalCredentialCreationsCannotOverwriteTheWinner():void {
  [$u,$sid]=$this->actor(false);$u->forceFill(['email_verified_at'=>now()])->save();$m=$this->method($u,'google');$a=bin2hex(random_bytes(24));$b=bin2hex(random_bytes(24));
  $input=['action'=>'establish','actor'=>$u->id,'session'=>$sid,'method'=>$m->id,'confirmed_at'=>time()];$this->race([$input+['password'=>$a],$input+['password'=>$b]]);
  $hash=$u->fresh()->password;self::assertNotNull($hash);self::assertSame(1,(int)\Illuminate\Support\Facades\Hash::check($a,$hash)+(int)\Illuminate\Support\Facades\Hash::check($b,$hash));
  self::assertSame(0,$this->database->connection()->table('sessions')->where('user_id',$u->id)->count());self::assertNotNull($m->fresh());
 }

}
