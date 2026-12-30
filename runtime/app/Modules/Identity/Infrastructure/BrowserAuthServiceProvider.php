<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\RegisterAccount;
use App\Modules\Identity\Http as IdentityHttp;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts as FortifyResponses;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\Sanctum;

final class BrowserAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving('auth', static function (\Illuminate\Auth\AuthManager $auth): void {
            $auth->provider('naturally', static fn ($app, array $configuration) => new LoginUserProvider($app['hash'], $configuration['model']));
        });
        Fortify::ignoreRoutes();
        $this->app->register(\Laravel\Fortify\FortifyServiceProvider::class);
        $this->app->register(\Laravel\Sanctum\SanctumServiceProvider::class);
        $this->app->bind(IdentityHttp\CreateUser::class, fn ($app) => new IdentityHttp\CreateUser($app->make(RegisterAccount::class), $app->make('auth')->createUserProvider('users')));
        $this->app->bind(\Laravel\Fortify\Http\Requests\LoginRequest::class, IdentityHttp\BoundedLoginRequest::class);
        $this->app->bind(\Laravel\Fortify\LoginRateLimiter::class, OpaqueLoginRateLimiter::class);
        $this->app->singleton(FortifyResponses\RegisterResponse::class, IdentityHttp\RegisteredResponse::class);
        $this->app->singleton(FortifyResponses\LoginResponse::class, IdentityHttp\AuthenticatedResponse::class);
        $this->app->singleton(FortifyResponses\LogoutResponse::class, IdentityHttp\SessionResponse::class);
        $this->app->singleton(FortifyResponses\PasswordConfirmedResponse::class, IdentityHttp\LocalPasswordConfirmedResponse::class);
        $this->app->singleton(FortifyResponses\PasswordUpdateResponse::class, IdentityHttp\PasswordChangedResponse::class);
    }

    public function boot(): void
    {
        Sanctum::getAccessTokenFromRequestUsing(static fn (): ?string => null);
        Fortify::createUsersUsing(IdentityHttp\CreateUser::class);
        Fortify::updateUserPasswordsUsing(IdentityHttp\UpdatePassword::class);
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(static fn ($user, $token): string => rtrim(config('app.url'), '/').'/auth/reset-password#'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()], '', '&', PHP_QUERY_RFC3986));
        \Illuminate\Auth\Notifications\VerifyEmail::createUrlUsing(static fn ($user): string => \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'identity.email.verify',
            \Illuminate\Support\Facades\Date::now()->addMinutes(60),
            [
                'id' => $user->getAuthIdentifier(),
                'hash' => sha1($user->getEmailForVerification()),
                'browser' => 1,
                'revision' => $user->email_verification_revision,
            ],
        ));
        Event::listen(Login::class, StampAuthentication::class);
        $this->app->afterResolving(RateLimiter::class, static function (RateLimiter $limiter): void {
            $limiter->for('identity-guest-session', static fn (Request $request) => Limit::perMinute(60)
                ->by(hash_hmac('sha256', 'guest-session-ip|'.$request->ip(), config('app.key'))));
            $limiter->for('identity-oauth-start', static function (Request $request): array {
                $key = config('app.key');
                $limits = [Limit::perMinute(30)->by(hash_hmac('sha256', 'oauth-start-ip|'.$request->ip(), $key))];
                $actor = $request->user('web');
                if ($actor !== null) {
                    $limits[] = Limit::perMinute(10)->by(hash_hmac('sha256', 'oauth-start-actor|'.$actor->getAuthIdentifier(), $key));
                }
                return $limits;
            });
            $limiter->for('identity-oauth-callback', static fn (Request $request) =>
                Limit::perMinute(60)->by(hash_hmac('sha256', 'oauth-callback-ip|'.$request->ip(), config('app.key'))));
            $limiter->for('identity-social-change', static fn (Request $request) => [
                Limit::perMinute(10)->by(hash_hmac('sha256', 'social-actor|'.$request->user()->getAuthIdentifier(), config('app.key'))),
                Limit::perMinute(30)->by(hash_hmac('sha256', 'social-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-session-change', static fn (Request $request) => [
                Limit::perMinute(10)->by(hash_hmac('sha256', 'session-actor|'.$request->user()->getAuthIdentifier(), config('app.key'))),
                Limit::perMinute(30)->by(hash_hmac('sha256', 'session-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-phone-change', static fn (Request $request) => [
                Limit::perMinute(10)->by(hash_hmac('sha256', 'phone-actor|'.$request->user()->getAuthIdentifier(), config('app.key'))),
                Limit::perMinute(30)->by(hash_hmac('sha256', 'phone-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-restoration-consume', static fn (Request $request) =>
                Limit::perMinute(10)->by(hash_hmac('sha256', 'restoration-consume|'.$request->ip(), config('app.key'))));
            $limiter->for('identity-restoration-request', static function (Request $request): array {
                $email = $request->input('email');
                $identity = is_string($email) ? strtolower(trim($email)) : '';
                return [
                    Limit::perMinute(5)->by(hash_hmac('sha256', 'restoration|'.$identity.'|'.$request->ip(), config('app.key'))),
                    Limit::perMinute(30)->by(hash_hmac('sha256', 'restoration-ip|'.$request->ip(), config('app.key'))),
                ];
            });
            $limiter->for('identity-email-change', static fn (Request $request) => Limit::perMinute(5)->by(hash_hmac('sha256', 'email-change|'.$request->user()->getAuthIdentifier().'|'.$request->ip(), config('app.key'))));
            $limiter->for('identity-mailbox-send', static fn (Request $request) => [
                Limit::perMinute(3)->by(hash_hmac('sha256', 'mailbox-session|'.$request->session()->getId(), config('app.key'))),
                Limit::perMinute(5)->by(hash_hmac('sha256', 'mailbox-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-mailbox-confirm', static fn (Request $request) => [
                Limit::perMinute(10)->by(hash_hmac('sha256', 'mailbox-confirm-session|'.$request->session()->getId(), config('app.key'))),
                Limit::perMinute(30)->by(hash_hmac('sha256', 'mailbox-confirm-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-password-establish', static fn (Request $request) => [
                Limit::perMinute(10)->by(hash_hmac('sha256', 'password-establish-actor|'.$request->user()->getAuthIdentifier(), config('app.key'))),
                Limit::perMinute(30)->by(hash_hmac('sha256', 'password-establish-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-public-profile', static fn (Request $request) => Limit::perMinute(120)
                ->by(hash_hmac('sha256','public-profile-ip|'.$request->ip(),config('app.key'))));
            $limiter->for('identity-directory', static fn (Request $request) => [
                Limit::perMinute(60)->by(hash_hmac('sha256','directory-actor|'.$request->user()->getAuthIdentifier(),config('app.key'))),
                Limit::perMinute(120)->by(hash_hmac('sha256','directory-ip|'.$request->ip(),config('app.key'))),
            ]);
            $limiter->for('identity-login', static function (Request $request): array {
                $identity = app(LoginThrottleIdentity::class)->forIdentifier($request->input('login', $request->input('email')));
                return [
                    Limit::perMinute(5)->by(hash_hmac('sha256', 'account|'.$identity.'|'.$request->ip(), config('app.key'))),
                    Limit::perMinute(30)->by(hash_hmac('sha256', 'ip|'.$request->ip(), config('app.key'))),
                ];
            });
            $limiter->for('identity-registration', static fn (Request $request) => Limit::perMinute(5)->by(hash_hmac('sha256', (string) $request->ip(), config('app.key'))));
            $limiter->for('identity-confirmation', static fn (Request $request) => Limit::perMinute(5)->by(hash_hmac('sha256', 'confirm|'.$request->user()->getAuthIdentifier().'|'.$request->ip(), config('app.key'))));
            $limiter->for('identity-verification-send', static fn (Request $request) => [
                Limit::perMinute(6)->by(hash_hmac('sha256', 'verification-send|'.$request->user()->getAuthIdentifier(), config('app.key'))),
                Limit::perMinute(30)->by(hash_hmac('sha256', 'verification-ip|'.$request->ip(), config('app.key'))),
            ]);
            $limiter->for('identity-verification-check', static function (Request $request): Limit {
                $actor = $request->user('web')?->getAuthIdentifier();
                $key = $actor === null ? 'verification-check-ip|'.$request->ip() : 'verification-check|'.$actor;

                return Limit::perMinute(12)->by(hash_hmac('sha256', $key, config('app.key')));
            });
            $limiter->for('identity-recovery', static function (Request $request): array {
                $email = $request->input('email');
                $identity = is_string($email) ? strtolower(trim($email)) : '';
                return [
                    Limit::perMinute(5)->by(hash_hmac('sha256', 'recovery|'.$identity.'|'.$request->ip(), config('app.key'))),
                    Limit::perMinute(30)->by(hash_hmac('sha256', 'recovery-ip|'.$request->ip(), config('app.key'))),
                ];
            });
            $limiter->for('identity-reset', static fn (Request $request) => Limit::perMinute(10)->by(hash_hmac('sha256', 'reset-ip|'.$request->ip(), config('app.key'))));
        });
        $router = $this->app->make('router');
        $router->aliasMiddleware('identity.throttle', IdentityHttp\Middleware\FailClosedThrottle::class);
        $router->aliasMiddleware('identity.boundary', IdentityHttp\Middleware\BrowserBoundary::class);
        $router->middlewareGroup('identity.browser', [
            IdentityHttp\Middleware\BrowserBoundary::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            IdentityHttp\Middleware\LimitGuestSessionCreation::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            IdentityHttp\Middleware\EnforceSessionAge::class,
            IdentityHttp\Middleware\EnforceSocialSession::class,
            \Laravel\Sanctum\Http\Middleware\AuthenticateSession::class,
            IdentityHttp\Middleware\VerifyBrowserRequest::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
        $this->loadRoutesFrom(__DIR__.'/../Http/routes.php');
    }
}
