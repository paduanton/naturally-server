<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class BrowserEmailVerificationTest extends BrowserTestCase
{
    private string $registrationPassword;
    public function testSignedVerificationAllowsWebmailNavigationButRejectsCrossOriginFetches(): void
    {
        $user = $this->register();
        $path = $this->path();
        $navigation = ['HTTP_ORIGIN' => null, 'HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document'];
        $this->browser('GET', $path, server: $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/email-verification?result=ready')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        self::assertNull($user->fresh()->email_verified_at);
        $this->browser('POST', '/api/v1/auth/email/verify', csrf: false, rawBody: '{}')->assertStatus(419);
        self::assertNull($user->fresh()->email_verified_at);
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertNoContent();
        self::assertNotNull($user->fresh()->email_verified_at);
        $this->browser('GET', str_replace(sha1($user->email), str_repeat('0', 40), $path), server: $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/email-verification?result=invalid');
        $this->browser('GET', $path, server: array_replace($navigation, ['HTTP_ORIGIN' => 'https://hostile.test']))->assertForbidden();
        $this->browser('GET', $path, server: array_replace($navigation, ['HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty']))->assertForbidden();
        $this->browser('GET', '/api/v1/auth/me', server: $navigation)->assertForbidden();
    }

    public function testVerificationEventFollowsOuterCommitAndRollbackLeavesNoVerifiedState(): void
    {
        $user = User::factory()->create();
        $case = $this->app->make(\App\Modules\Identity\Application\VerifyEmail::class);
        $input = new \App\Modules\Identity\Application\EmailVerificationInput($user->id, $user->id, sha1($user->email));
        $events = 0;
        Event::listen(Verified::class, static function () use (&$events): void { $events++; });
        $db = $this->database->connection();
        $db->beginTransaction();
        try { $case->handle($input); self::assertSame(0, $events); }
        finally { $db->rollBack(); }
        self::assertNull($user->fresh()->email_verified_at);
        self::assertSame(0, $events);
        $db->beginTransaction();
        try { $case->handle($input); self::assertSame(0, $events); $db->commit(); }
        finally { if ($db->transactionLevel() > 0) { $db->rollBack(); } }
        self::assertNotNull($user->fresh()->email_verified_at);
        self::assertSame(1, $events);
    }

    public function testDeletedAccountCannotBeVerifiedThroughApplicationCase(): void
    {
        $user = User::factory()->create();
        $user->delete();
        $this->expectException(\App\Modules\Identity\Application\EmailVerificationDenied::class);
        $this->app->make(\App\Modules\Identity\Application\VerifyEmail::class)->handle(new \App\Modules\Identity\Application\EmailVerificationInput($user->id, $user->id, sha1($user->email)));
    }

    private function register(): User
    {
        $this->bootstrapBrowser();
        $suffix = bin2hex(random_bytes(4));
        $password = $this->registrationPassword = bin2hex(random_bytes(24));
        $this->browser('POST', '/api/v1/auth/register', ['name' => 'Synthetic Name', 'username' => 'user'.$suffix, 'email' => $suffix.'@example.test', 'password' => $password, 'password_confirmation' => $password])->assertCreated();
        return User::query()->sole();
    }

    private function path(): string
    {
        $messages = $this->app->make('mail.manager')->mailer()->getSymfonyTransport()->messages();
        $links = [];
        foreach ($messages as $message) {
            preg_match_all(
                '~https://naturally\.test/api/v1/auth/email/verify/[^"<>\s]+~',
                $message->getOriginalMessage()->getHtmlBody() ?? '',
                $matches,
            );
            array_push($links, ...array_unique($matches[0]));
        }
        self::assertCount(1, $links, 'Expected exactly one signed verification link.');
        $parts = parse_url(html_entity_decode($links[0]));
        return $parts['path'].'?'.$parts['query'];
    }

    public function testRegistrationSendsSignedLinkAndVerificationIsIdempotent(): void
    {
        $user = $this->register();
        self::assertNull($user->email_verified_at);
        $path = $this->path();
        $events = 0;
        Event::listen(Verified::class, static function () use (&$events): void { $events++; });
        $this->browser('HEAD', $path)->assertStatus(405);
        $this->browser('GET', $path, server: ['HTTP_SEC_PURPOSE' => 'prefetch'])->assertNoContent();
        self::assertNull($user->fresh()->email_verified_at);
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertForbidden();
        $this->browser('GET', $path)->assertStatus(303)->assertHeader('Location', '/auth/email-verification?result=ready');
        self::assertNull($user->fresh()->email_verified_at);
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{')->assertBadRequest();
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '[]')->assertUnprocessable();
        $this->browser('POST', '/api/v1/auth/email/verify', ['unexpected' => true])->assertUnprocessable();
        self::assertNull($user->fresh()->email_verified_at);
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertNoContent();
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertNoContent();
        self::assertNotNull($user->fresh()->email_verified_at);
        self::assertSame(1, $events);
        $this->browser('GET', '/api/v1/auth/me')->assertJsonPath('data.email_verified', true);
    }

    public function testForeignActorCannotUseAnotherAccountsValidLink(): void
    {
        $user = $this->register();
        $path = $this->path();
        $password = bin2hex(random_bytes(24));
        $other = User::factory()->create(['password' => $password]);
        $this->browserCookies = [];
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $other->email, 'password' => $password])->assertNoContent();
        $this->browser('GET', $path)->assertStatus(303)
            ->assertHeader('Location', '/auth/email-verification?result=account-mismatch');
        $this->browser('GET', $this->apiPath($user))->assertForbidden();
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertForbidden();
        $this->browser('GET', '/api/v1/auth/me')->assertJsonPath('data.id', $other->id);
        self::assertNull($user->fresh()->email_verified_at);
        self::assertNull($other->fresh()->email_verified_at);
    }

    public function testExpiredTamperedAndSupersededEmailProofsFail(): void
    {
        $user = $this->register();
        $path = $this->apiPath($user);
        $this->browser('GET', str_replace(sha1($user->email), str_repeat('0', 40), $path))
            ->assertForbidden()->assertHeader('Referrer-Policy', 'no-referrer');
        Date::setTestNow(Date::now()->addMinutes(61));
        try { $this->browser('GET', $path)->assertForbidden(); }
        finally { Date::setTestNow(); }
        $user->forceFill(['email' => bin2hex(random_bytes(8)).'@example.test'])->save();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => $this->registrationPassword])->assertNoContent();
        $this->browser('GET', $path)->assertForbidden();
        self::assertNull($user->fresh()->email_verified_at);
    }

    private function apiPath(User $user): string
    {
        $link = URL::temporarySignedRoute('identity.email.verify', Date::now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
        $parts = parse_url($link);

        return $parts['path'].'?'.$parts['query'];
    }

    public function testProgrammaticVerificationRetainsItsJsonContract(): void
    {
        $user = $this->register();
        $path = $this->apiPath($user);
        $this->browser('GET', $path)->assertNoContent()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->browser('GET', $path)->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertJsonPath('data.email_verified', true);
    }

    public function testEmailIntentSurvivesActualLoginSessionRotation(): void
    {
        $user = $this->register();
        $path = $this->path();
        $this->browserCookies = [];
        $this->browser('GET', $path, server: ['HTTP_ACCEPT' => 'text/html', 'HTTP_ORIGIN' => null])
            ->assertStatus(303)->assertHeader('Location', '/auth/login?intent=email-verification');
        $guestSession = $this->app->make('session')->driver()->getId();
        self::assertNull($user->fresh()->email_verified_at);

        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertUnauthorized();
        $this->browser('POST', '/api/v1/auth/login', [
            'login' => $user->email,
            'password' => $this->registrationPassword,
        ])->assertNoContent();
        $session = $this->app->make('session')->driver()->getId();
        self::assertFalse(hash_equals($guestSession, $session));
        self::assertNull($this->database->connection()->table('sessions')->find($guestSession));
        self::assertNull($user->fresh()->email_verified_at);
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertJsonPath('data.email_verified', true);
    }

    public function testExpiredIntentAndReplacedDeliveryAreRejected(): void
    {
        $user = $this->register();
        $path = $this->path();
        $this->browser('GET', $path)->assertStatus(303);

        Date::setTestNow(Date::now()->addMinutes(61));
        try {
            $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertForbidden();
            $this->browser('GET', $path)->assertStatus(303)
                ->assertHeader('Location', '/auth/email-verification?result=invalid');
        } finally {
            Date::setTestNow();
        }

        $this->browser('POST', '/api/v1/auth/email/verification-notification')->assertAccepted();
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertForbidden();
        self::assertNull($user->fresh()->email_verified_at);
    }

    public function testVerificationRateLimitPreservesRetryAfter(): void
    {
        $this->register();
        $path = $this->path();
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->browser('GET', $path)->assertStatus(303);
        }
        $this->browser('GET', $path)->assertStatus(303)
            ->assertHeader('Location', '/auth/email-verification?result=rate-limited')
            ->assertHeader('Retry-After');
        $this->browser('POST', '/api/v1/auth/email/verify', rawBody: '{}')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function testUnavailableMailTransportDoesNotTurnPersistedRegistrationIntoFailure(): void
    {
        $this->app->make('config')->set('mail.default', 'smtp');
        $this->app->make('config')->set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => 'redis', 'port' => 1, 'timeout' => 0.2, 'require_tls' => false]);
        $user = $this->register();
        self::assertNull($user->email_verified_at);
        $this->browser('GET', '/api/v1/auth/me')->assertOk();
    }
}
