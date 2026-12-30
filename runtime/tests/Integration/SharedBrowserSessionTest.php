<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Process;
use Tests\Support\BrowserTestCase;

#[CoversNothing]
final class SharedBrowserSessionTest extends BrowserTestCase
{
    private function actor():User {
        $password=bin2hex(random_bytes(24));$u=User::factory()->create(['password'=>$password]);$this->bootstrapBrowser();$this->browser('POST','/api/v1/auth/login',['email'=>$u->email,'password'=>$password])->assertNoContent();return $u;
    }
    private function independentRequest(string $method='GET',string $path='/api/v1/auth/me',bool $csrf=true):array {
        $dir='/run/runtime/browser-instance-'.bin2hex(random_bytes(8));mkdir($dir,0700);$file=$dir.'/input.json';$process=null;
        try {
            file_put_contents($file,json_encode(['prefix'=>$this->database->connection()->getTablePrefix(),'method'=>$method,'path'=>$path,'csrf'=>$csrf,'cookies'=>$this->browserCookies,'ip'=>$this->browserIp],JSON_THROW_ON_ERROR));chmod($file,0600);
            $process=new Process(['php',dirname(__DIR__).'/Support/browser-instance-worker.php',$file],dirname(__DIR__,2),timeout:25);$process->run();self::assertTrue($process->isSuccessful(),'Independent browser instance failed.');
            return json_decode($process->getOutput(),true,flags:JSON_THROW_ON_ERROR);
        } finally {if($process!==null&&$process->isRunning()){$process->stop();}if(is_file($file)){unlink($file);}rmdir($dir);}
    }
    public function testIndependentInstancesShareEncryptedNativeSessionAndObserveLogoutRevocation():void {
        $u=$this->actor();$sid=$this->app->make('session')->driver()->getId();
        foreach([1,2]as$instance){self::assertSame(['status'=>200,'actor'=>$u->id],$this->independentRequest());}
        self::assertSame(419,$this->independentRequest('POST','/api/v1/auth/logout',false)['status']);self::assertSame(200,$this->independentRequest()['status']);
        self::assertSame(204,$this->independentRequest('POST','/api/v1/auth/logout')['status']);self::assertSame(['status'=>401,'actor'=>null],$this->independentRequest());
        self::assertSame(0,$this->database->connection()->table('sessions')->where('id',$sid)->whereNotNull('user_id')->count());$this->browser('GET','/api/v1/auth/me')->assertUnauthorized();
    }
    public function testAnotherInstanceRejectsCredentialRevisionAndSoftDeletedAccount():void {
        $u=$this->actor();self::assertSame(200,$this->independentRequest()['status']);$u->forceFill(['password'=>bin2hex(random_bytes(24))])->save();self::assertSame(401,$this->independentRequest()['status']);
        $this->browserCookies=[];$u=$this->actor();self::assertSame(200,$this->independentRequest()['status']);$u->delete();self::assertSame(401,$this->independentRequest()['status']);
    }
}
