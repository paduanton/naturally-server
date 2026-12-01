<?php

declare(strict_types=1);

use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthStateStore;
use App\Modules\Identity\Domain\SocialProvider;
use App\Shared\Infrastructure\RuntimeApplicationFactory;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

try {
    $input = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $app = RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
    $app->make(Kernel::class)->bootstrap();
    if (!$app->environment('testing')) {
        throw new RuntimeException();
    }

    $context = new OAuthContext($input['session'], null);
    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);
    if (fgets(STDIN) !== "GO\n") {
        throw new RuntimeException();
    }

    $app->make(OAuthStateStore::class)->consume($context, SocialProvider::Facebook, $input['state']);
    fwrite(STDOUT, "ACCEPTED\n");
} catch (OAuthDenied) {
    fwrite(STDOUT, "REJECTED\n");
} catch (Throwable) {
    fwrite(STDERR, "OAuth state consumer failed.\n");
    exit(1);
}
