<?php
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';
try {
    $input = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    if (!preg_match('/\Afoundation_[a-f0-9]{16}_\z/D', $input['prefix'])) { throw new RuntimeException(); }
    $app = \App\Shared\Infrastructure\RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!$app->environment('testing')) { throw new RuntimeException(); }
    $app->make('config')->set('database.connections.mysql.prefix', $input['prefix']);
    $app->make('db')->purge('mysql');
    $context = new \App\Modules\Identity\Application\OAuthContext($input['session'], null);
    $proof = new \App\Modules\Identity\Application\SocialRegistrationProof('facebook', $input['subject'], null, false, $input['issued_at'], isset($input['grant']) ? \App\Modules\Identity\Domain\EnrollmentToken::fromString($input['grant']) : null);
    $store = $app->make(\App\Modules\Identity\Application\EnrollmentChallenges::class);
    $wait = static function () use ($input): void {
        echo "WAITING\n"; flush(); $deadline = microtime(true) + 15;
        while (!is_file($input['barrier'])) { if (microtime(true) > $deadline) { throw new RuntimeException(); } usleep(10000); }
    };
    if ($input['action'] === 'register') {
        $announced = false;
        $app->make('db')->connection()->beforeExecuting(static function (string $query) use (&$announced, $wait): void {
            if (!$announced && str_contains(strtolower($query), 'insert into') && str_contains($query, 'users')) { $announced = true; $wait(); }
        });
        $app->make(\App\Modules\Identity\Application\RegisterSocialAccount::class)->handle(new \App\Modules\Identity\Application\SocialRegistrationInput('Synthetic Person', $input['username'], $input['email'], $proof), $context);
    } else {
        $wait();
        match ($input['action']) {
            'consume' => $store->consume($context, $proof, \App\Modules\Identity\Domain\EnrollmentToken::fromString($input['token'])),
            'issue' => $store->issue($context, $proof->verifyMailbox(\App\Modules\Identity\Domain\EmailAddress::fromString($input['email']), time()), \App\Modules\Identity\Domain\EnrollmentToken::fromString($input['token'])),
            'cancel' => $store->forget($context, $proof),
            default => throw new RuntimeException(),
        };
    }
    echo "ACCEPTED\n";
} catch (\App\Modules\Identity\Application\OAuthDenied|\App\Modules\Identity\Application\RegistrationConflict|\DomainException) {
    echo "REJECTED\n";
} catch (Throwable) { fwrite(STDERR, "Enrollment operation failed.\n"); exit(1); }
