<?php

declare(strict_types=1);

use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Shared\Infrastructure\RuntimeApplicationFactory;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

try {
    $app = RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
    $app->make(Kernel::class)->bootstrap();
    if (!$app->environment('testing')) {
        throw new RuntimeException('Unexpected enrollment worker environment.');
    }
    echo "READY\n";
    flush();
    $data = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $app->make(EnrollmentChallenges::class)->consume(
        new OAuthContext($data['session'], null),
        new SocialRegistrationProof('facebook', $data['subject'], null, false, $data['issued_at']),
        EnrollmentToken::fromString($data['token']),
    );
    echo "ACCEPTED\n";
} catch (OAuthDenied) {
    echo "DENIED\n";
} catch (Throwable) {
    fwrite(STDERR, "Enrollment worker failed.\n");
    exit(1);
}
