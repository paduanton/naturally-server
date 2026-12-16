<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\LocalPasswordEstablishment;
use App\Modules\Identity\Application\MailboxVerificationDelivery;
use App\Modules\Identity\Application\OAuthClock;
use App\Modules\Identity\Application\OAuthFlowPolicy;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Application\PublicAccountReader;
use App\Modules\Identity\Application\SocialAuthenticationStore;
use App\Modules\Identity\Application\SocialRegistrationStore;
use App\Modules\Identity\Application\SocialRestoration;
use App\Modules\Identity\Infrastructure\Persistence\MysqlLocalPasswordEstablishment;
use App\Modules\Identity\Infrastructure\Persistence\MysqlPublicAccountReader;
use App\Modules\Identity\Infrastructure\Persistence\MysqlSocialAuthenticationStore;
use App\Modules\Identity\Infrastructure\Persistence\MysqlSocialRegistrationStore;
use App\Modules\Identity\Infrastructure\Persistence\MysqlSocialRestoration;
use App\Shared\Infrastructure\RuntimeConfiguration;
use GuzzleHttp\Client;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Modules\Identity\Application\ActiveAccountLock::class, Persistence\MysqlActiveAccountLock::class);
        $this->app->bind(\App\Modules\Identity\Application\PublicAuthorReader::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlPublicAuthorReader::class);
        $this->app->bind(\App\Modules\Identity\Application\SessionAuthorization::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlSessionAuthorization::class);
        $this->app->bind(\App\Modules\Identity\Application\AccountNotices::class, NativeAccountNotices::class);
        $this->app->bind(OAuthClock::class, FrameworkOAuthClock::class);
        $this->app->bind(LocalPasswordEstablishment::class, MysqlLocalPasswordEstablishment::class);
        $this->app->bind(SocialRestoration::class, MysqlSocialRestoration::class);
        $this->app->bind(EnrollmentChallenges::class, RedisEnrollmentChallenges::class);
        $this->app->bind(PublicAccountReader::class, MysqlPublicAccountReader::class);
        $this->app->bind(MailboxVerificationDelivery::class, NativeMailboxVerificationDelivery::class);
        $this->app->bind(SocialAuthenticationStore::class, MysqlSocialAuthenticationStore::class);
        $this->app->bind(SocialRegistrationStore::class, MysqlSocialRegistrationStore::class);
        $this->app->bind(OAuthFlowPolicy::class, static fn ($app) => new OAuthFlowPolicy(
            $app->make(SocialAuthenticationStore::class),
            $app->make(OAuthClock::class),
            $app->make('config')->get('auth.password_timeout'),
        ));
        $this->app->bind(OAuthProvider::class, static fn ($app) => new SocialiteOAuthProvider(
            $app->make(RuntimeConfiguration::class),
            new Client([
                'verify' => true, 'allow_redirects' => false, 'http_errors' => true,
                'timeout' => 10, 'connect_timeout' => 3,
            ]),
        ));
        $this->app->bind(\App\Modules\Identity\Application\OAuthStateStore::class, RedisOAuthStateStore::class);
        $this->app->bind(\App\Modules\Identity\Application\SocialLinkStore::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlSocialLinkStore::class);
        $this->app->bind(\App\Modules\Identity\Application\SocialAccountStore::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlSocialAccountStore::class);
        $this->app->bind(\App\Modules\Identity\Application\SessionRemoval::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlSessionRemoval::class);
        $this->app->bind(\App\Modules\Identity\Application\SessionInventory::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlSessionInventory::class);
        $this->app->bind(\App\Modules\Identity\Application\MobilePhoneValidation::class, LibphonenumberMobileValidation::class);
        $this->app->bind(\App\Modules\Identity\Application\PhoneContactStore::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlPhoneContactStore::class);
        $this->app->bind(\App\Modules\Identity\Application\RestorationConsumer::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlRestorationConsumer::class);
        $this->app->bind(\App\Modules\Identity\Application\RestorationDelivery::class, RestorationLinkDelivery::class);
        $this->app->bind(\App\Modules\Identity\Application\AccountDeletion::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlAccountDeletion::class);
        $this->app->bind(\App\Modules\Identity\Application\EmailMutation::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlEmailMutation::class);
        $this->app->bind(\App\Modules\Identity\Application\ProfileMutation::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlProfileMutation::class);
        $this->app->register(BrowserAuthServiceProvider::class);
        $this->app->bind(\App\Modules\Identity\Application\RecoveryConsumer::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlRecoveryConsumer::class);
        $this->app->bind(\App\Modules\Identity\Application\RecoveryDelivery::class, RecoveryLinkDelivery::class);
        $this->app->bind(\App\Modules\Identity\Application\EmailVerificationStore::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlEmailVerificationStore::class);
        $this->app->bind(\App\Modules\Identity\Application\VerificationDelivery::class, EmailVerificationDelivery::class);
        $this->app->bind(\App\Modules\Identity\Application\PasswordMutation::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlPasswordMutation::class);
        $this->app->bind(\App\Modules\Identity\Application\SessionRevocation::class, \App\Modules\Identity\Infrastructure\Persistence\MysqlSessionRevocation::class);
        $this->app->bind(\App\Modules\Identity\Application\AccountReader::class, \App\Modules\Identity\Infrastructure\Persistence\EloquentAccountReader::class);
        $this->app->bind(\App\Modules\Identity\Application\RegistrationStore::class, \App\Modules\Identity\Infrastructure\Persistence\EloquentRegistrationStore::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
    }
}
