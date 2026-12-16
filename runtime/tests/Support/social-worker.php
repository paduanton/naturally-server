<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
try {
 $input=json_decode(file_get_contents($argv[1]),true,flags:JSON_THROW_ON_ERROR);
 if(!preg_match('/\Afoundation_[a-f0-9]{16}_\z/D',$input['prefix'])){throw new RuntimeException();}
 $app=\App\Shared\Infrastructure\RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__,2));$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(!$app->environment('testing')){throw new RuntimeException();}
 $app->make('config')->set('database.connections.mysql.prefix',$input['prefix']);$app->make('db')->purge('mysql');
    \Illuminate\Support\Facades\Mail::fake();
 $wait=static function()use($input):void {echo "WAITING\n";flush();$deadline=microtime(true)+15;while(!is_file($input['barrier'])){if(microtime(true)>$deadline){throw new RuntimeException();}usleep(10000);}};
 if($input['action']==='state'){$wait();$app->make(\App\Modules\Identity\Application\OAuthStateStore::class)->consume(new \App\Modules\Identity\Application\OAuthContext($input['session'],null),\App\Modules\Identity\Domain\SocialProvider::Facebook,$input['state']);}
 else {
  $announced=false;$app->make('db')->connection()->beforeExecuting(static function(string$query)use(&$announced,$input,$wait):void {$query=strtolower($query);$target=$input['action']==='register'?str_contains($query,'insert into')&&str_contains($query,'users'):str_contains($query,'for update')&&str_contains($query,'users');if(!$announced&&$target){$announced=true;$wait();}});
  match($input['action']){
   'restore'=>$app->make(\App\Modules\Identity\Application\RestoreSocialAccount::class)->handle(\App\Modules\Identity\Domain\SocialIdentity::fromProvider(\App\Modules\Identity\Domain\SocialProvider::Google,$input['subject'],null,false)),
   'establish'=>$app->make(\App\Modules\Identity\Application\EstablishLocalPassword::class)->handle(new \App\Modules\Identity\Application\SocialCredentialProof(new \App\Modules\Identity\Application\SessionActor($input['actor'],$input['session']),$input['method'],$input['confirmed_at']),$input['password']),
   'link'=>$app->make(\App\Modules\Identity\Application\LinkSocialAccount::class)->handle(new \App\Modules\Identity\Application\SessionActor($input['actor'],$input['session']),\App\Modules\Identity\Domain\SocialIdentity::fromProvider(\App\Modules\Identity\Domain\SocialProvider::Google,$input['subject'],null,false)),
   'remove'=>$app->make(\App\Modules\Identity\Application\ManageSocialAccounts::class)->remove(new \App\Modules\Identity\Application\SessionActor($input['actor'],$input['session']),$input['method']),
   'register'=>$app->make(\App\Modules\Identity\Application\RegisterSocialAccount::class)->handle(new \App\Modules\Identity\Application\SocialRegistrationInput('Synthetic Person',$input['username'],$input['email'],new \App\Modules\Identity\Application\SocialRegistrationProof('google',$input['subject'],$input['email'],true,time()))),
   default=>throw new RuntimeException(),
  };
 }
 echo "ACCEPTED\n";
    echo 'NOTICES '.\Illuminate\Support\Facades\Mail::sent(\App\Modules\Identity\Infrastructure\AccountNoticeMail::class)->count()."\n";
}catch(\App\Modules\Identity\Application\OAuthDenied|\App\Modules\Identity\Application\InactiveSession|\App\Modules\Identity\Application\RegistrationConflict|\App\Modules\Identity\Application\SocialAccountRemovalConflict|\DomainException){echo "REJECTED\n";
    echo 'NOTICES '.\Illuminate\Support\Facades\Mail::sent(\App\Modules\Identity\Infrastructure\AccountNoticeMail::class)->count()."\n";}
catch(Throwable){fwrite(STDERR,"Social operation failed.\n");exit(1);}
