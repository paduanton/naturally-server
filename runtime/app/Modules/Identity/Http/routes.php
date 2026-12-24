<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Controllers\CsrfCookieController;

Route::prefix('api/v1/users/me')->middleware(['identity.browser', 'auth:web'])->group(static function (): void {
    Route::get('social-accounts', [SocialAccountsController::class, 'index'])->name('identity.social.index');
    Route::post('social-accounts/{provider}/authorization', [OAuthController::class, 'link'])
        ->where('provider', 'google|facebook|x')
        ->middleware([Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-oauth-start'])
        ->name('identity.social.link');
    Route::delete('social-accounts/{account}', [SocialAccountsController::class, 'destroy'])
        ->where('account', '[1-9][0-9]*')
        ->middleware([Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-social-change'])
        ->name('identity.social.destroy');
    Route::get('phones', [PhoneContactsController::class, 'index'])->name('identity.phones.index');
    Route::patch('phones/{phone}', [PhoneContactsController::class, 'update'])->where('phone', '[1-9][0-9]*')->middleware([Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-phone-change'])->name('identity.phones.update');
    Route::post('phones', [PhoneContactsController::class, 'store'])->middleware([Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-phone-change'])->name('identity.phones.store');
    Route::delete('phones/{phone}', [PhoneContactsController::class, 'destroy'])->where('phone', '[1-9][0-9]*')->middleware([Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-phone-change'])->name('identity.phones.destroy');
    Route::patch('', UpdateProfile::class)->middleware(Middleware\RequireRecentAuthentication::class)->name('identity.account.profile');
    Route::delete('', DeleteCurrentAccount::class)->middleware(Middleware\RequireRecentAuthentication::class)->name('identity.account.delete');
    Route::put('email', UpdateEmail::class)->middleware([Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-email-change'])->name('identity.account.email');
});

Route::prefix('api/v1/auth')->middleware('identity.browser')->group(static function (): void {
    Route::post('social/registration/email', [MailboxProofController::class, 'request'])
        ->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-mailbox-send'])
        ->block(20, 3)->name('identity.social.mailbox.request');
    Route::post('social/registration/email/verify', [MailboxProofController::class, 'confirm'])
        ->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-mailbox-confirm'])
        ->block(20, 3)->name('identity.social.mailbox.confirm');
    Route::delete('social/registration', [SocialRegistrationController::class, 'cancel'])->middleware(Middleware\RequireGuest::class)->block(20, 3)->name('identity.social.registration.cancel');
    Route::get('social/registration', [SocialRegistrationController::class, 'show'])
        ->middleware(Middleware\RequireGuest::class)->name('identity.social.registration.show');
    Route::post('social/registration', [SocialRegistrationController::class, 'store'])
        ->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-registration'])
        ->block(20, 3)->name('identity.social.registration.store');
    Route::post('social/{provider}/restoration', [OAuthController::class, 'restore'])
        ->where('provider', 'google|facebook|x')
        ->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-oauth-start'])
        ->name('identity.social.restore');
    Route::post('social/{provider}/authorization', [OAuthController::class, 'login'])
        ->where('provider', 'google|facebook|x')
        ->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-oauth-start'])
        ->name('identity.social.login');
    Route::post('social/{provider}/confirmation', [OAuthController::class, 'confirm'])
        ->where('provider', 'google|facebook|x')
        ->middleware(['auth:web', 'identity.throttle:identity-oauth-start'])
        ->name('identity.social.confirm');
    Route::get('social/{provider}/callback', [OAuthController::class, 'callback'])
        ->where('provider', 'google|facebook|x')
        ->middleware('identity.throttle:identity-oauth-callback')
        ->name('identity.social.callback');
    Route::post('account/restore', ConsumeRestoration::class)->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-restoration-consume'])->name('identity.account.restoration.consume');
    Route::post('account/restoration', RequestRestoration::class)->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-restoration-request'])->name('identity.account.restoration.request');
    Route::get('csrf-cookie', [CsrfCookieController::class, 'show'])->name('identity.csrf');
    Route::get('me', CurrentAccount::class)->middleware('auth:sanctum')->name('identity.me');
    Route::get('email/verify/{id}/{hash}', VerifyEmail::class)
        ->whereNumber('id')->where('hash', '[a-f0-9]{40}')
        ->middleware('identity.throttle:identity-verification-check')
        ->block(20, 3)->name('identity.email.verify');
    Route::post('email/verify', [VerifyEmail::class, 'confirm'])
        ->middleware(['auth:web', 'identity.throttle:identity-verification-check'])
        ->block(20, 3)->name('identity.email.confirm');
    Route::post('email/verification-notification', ResendVerification::class)->middleware(['auth:web', 'identity.throttle:identity-verification-send'])->name('identity.email.send');
    Route::post('password/recovery', RequestRecovery::class)->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-recovery'])->name('identity.password.recovery');
    Route::post('password/reset', ResetPassword::class)->middleware([Middleware\RequireGuest::class, 'identity.throttle:identity-reset'])->name('identity.password.reset');
    Route::post('logout', [\Laravel\Fortify\Http\Controllers\AuthenticatedSessionController::class, 'destroy'])->middleware('auth:web')->name('identity.logout');
    Route::delete('sessions/others', RevokeOtherSessions::class)->middleware(['auth:web', Middleware\RequireRecentAuthentication::class])->name('identity.sessions.others');
    Route::get('sessions', CurrentSessions::class)->middleware('auth:web')->name('identity.sessions.index');
    Route::delete('sessions/{session}', RevokeSessionEndpoint::class)->where('session', '[a-f0-9]{64}')->middleware(['auth:web', Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-session-change'])->name('identity.sessions.destroy');
    Route::post('password/confirm', [BoundedPasswordConfirmation::class, 'store'])->middleware(['auth:web', 'identity.throttle:identity-confirmation'])->name('identity.password.confirm');
    Route::post('password', EstablishPassword::class)
        ->middleware(['auth:web', Middleware\RequireRecentAuthentication::class, 'identity.throttle:identity-password-establish'])
        ->name('identity.password.establish');
    Route::put('password', [\Laravel\Fortify\Http\Controllers\PasswordController::class, 'update'])->middleware(['auth:web', Middleware\RequireRecentAuthentication::class])->name('identity.password.update');
    Route::post('register', [\Laravel\Fortify\Http\Controllers\RegisteredUserController::class, 'store'])->middleware([\App\Modules\Identity\Http\Middleware\RequireGuest::class, 'identity.throttle:identity-registration'])->name('identity.register');
    Route::post('login', [\Laravel\Fortify\Http\Controllers\AuthenticatedSessionController::class, 'store'])->middleware([\App\Modules\Identity\Http\Middleware\RequireGuest::class, 'identity.throttle:identity-login'])->name('identity.login');
});

Route::get('api/v1/users/{username}', PublicProfile::class)
    ->where('username', '[A-Za-z0-9._]{4,20}')
    ->middleware([Middleware\BrowserBoundary::class, 'identity.throttle:identity-public-profile'])
    ->name('identity.users.profile');

Route::get('api/v1/users', DirectoryController::class)
    ->middleware(['identity.browser', 'auth:web', 'identity.throttle:identity-directory'])
    ->name('identity.users.index');
