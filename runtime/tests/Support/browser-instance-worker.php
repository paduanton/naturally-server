<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
try {
    $input=json_decode(file_get_contents($argv[1]),true,flags:JSON_THROW_ON_ERROR);
    if(!preg_match('/\Afoundation_[a-f0-9]{16}_\z/D',$input['prefix']) || !in_array([$input['method'],$input['path']],[['GET','/api/v1/auth/me'],['POST','/api/v1/auth/logout']],true)){throw new RuntimeException();}
    $app=\App\Shared\Infrastructure\RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__,2));
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if(!$app->environment('testing')){throw new RuntimeException();}
    $app->make('config')->set('database.connections.mysql.prefix',$input['prefix']);$app->make('db')->purge('mysql');
    $server=['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json','HTTP_ORIGIN'=>'https://naturally.test','REMOTE_ADDR'=>$input['ip']];
    if($input['csrf']){$server['HTTP_X_XSRF_TOKEN']=urldecode($input['cookies']['XSRF-TOKEN']??'');}
    $request=\Illuminate\Http\Request::create('https://naturally.test'.$input['path'],$input['method'],[],$input['cookies'],[],$server,'{}');
    $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$response=$kernel->handle($request);
    $body=json_decode($response->getContent(),true);$status=$response->getStatusCode();$actor=$body['data']['id']??null;
    $kernel->terminate($request,$response);
    // Never print cookies, headers, request bodies, credentials or provider proof.
    echo json_encode(['status'=>$status,'actor'=>$actor],JSON_THROW_ON_ERROR);
}catch(Throwable){fwrite(STDERR,"Browser instance request failed.\n");exit(1);}
