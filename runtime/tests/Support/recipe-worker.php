<?php

declare(strict_types=1);

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\ManageIngredients;
use App\Shared\Infrastructure\RuntimeApplicationFactory;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

try {
    $input = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $app = RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
    $app->make(Kernel::class)->bootstrap();
    if (!$app->environment('testing') || !preg_match('/\Afoundation_[a-f0-9]{16}_\z/', $input['prefix'])) {
        throw new RuntimeException();
    }

    $app->make('config')->set('database.connections.mysql.prefix', $input['prefix']);
    $app->make('db')->purge('mysql');
    $announced = false;
    $app->make('db')->connection()->beforeExecuting(static function (string $query) use (&$announced, $input): void {
        if (!$announced && str_contains(strtolower($query), 'for update') && str_contains($query, $input['prefix'].'users')) {
            $announced = true;
            echo "WAITING\n";
            flush();
        }
    });

    $actor = new SessionActor($input['actor'], $input['session']);
    $app->make(ManageIngredients::class)->replace($actor, $input['recipe'], $input['ingredients']);
    echo "ACCEPTED\n";
} catch (Throwable) {
    fwrite(STDERR, "Recipe worker failed.\n");
    exit(1);
}
