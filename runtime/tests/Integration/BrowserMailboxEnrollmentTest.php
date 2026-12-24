<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\MailboxVerificationNotice;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Identity\Infrastructure\RestorationTokenRepository;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
use Tests\Support\FakeOAuthProvider;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class BrowserMailboxEnrollmentTest extends BrowserTestCase
{
    private const string PATH = '/api/v1/auth/social/registration/email';
    private const string REGISTRATION = '/api/v1/auth/social/registration';
    private FakeOAuthProvider $provider;
    /** @var list<array{OAuthContext, SocialRegistrationProof}> */
    private array $contexts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->provider = new FakeOAuthProvider();
        $this->app->instance(OAuthProvider::class, $this->provider);
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->contexts as [$context, $proof]) {
                $this->app->make(EnrollmentChallenges::class)->forget($context, $proof);
            }
            foreach ($this->provider->authorizations as $authorization) {
                $key = 'identity:oauth:'.hash_hmac('sha256', $authorization->state(), config('app.key'));
                Redis::connection('cache')->del($key);
            }
        } finally {
            Date::setTestNow();
            parent::tearDown();
        }
    }

    public function test_request_accepts_only_a_guest_with_pending_registration_and_csrf(): void
    {
        $email = ['email' => 'selected@example.test'];
        $this->bootstrapBrowser();
        $this->browser('POST', self::PATH, $email)->assertUnauthorized();
        $this->startPendingRegistration();
        $this->browser('POST', self::PATH, $email, csrf: false)->assertStatus(419);
        $this->browser('POST', self::PATH, $email + ['verified' => true])->assertUnprocessable();
        $this->browser('POST', self::PATH.'?unexpected=field', $email)->assertBadRequest();
        $this->browser('POST', self::PATH, $email)
            ->assertStatus(202)->assertHeader('Cache-Control', 'no-store, private')->assertContent('');
        Mail::assertSentCount(1);
        self::assertSame(0, User::count());
    }

    public function test_send_limits_follow_session_and_ip(): void
    {
        $this->startPendingRegistration();
        for ($index = 0; $index < 3; $index++) {
            $this->browser('POST', self::PATH, ['email' => "selected$index@example.test"])->assertStatus(202);
        }
        $this->browser('POST', self::PATH, ['email' => 'fourth@example.test'])->assertTooManyRequests();

        $this->browserCookies = [];
        $this->startPendingRegistration();
        for ($index = 0; $index < 2; $index++) {
            $this->browser('POST', self::PATH, ['email' => "new$index@example.test"])->assertStatus(202);
        }
        $this->browser('POST', self::PATH, ['email' => 'sixth@example.test'])->assertTooManyRequests();
        Mail::assertSentCount(5);
    }

    public function test_original_guest_can_confirm_once_without_opening_an_account_session(): void
    {
        $this->startPendingRegistration();
        $this->browser('POST', self::PATH, ['email' => 'selected@example.test'])->assertStatus(202);
        $token = $this->deliveredToken();
        $payload = ['token' => $token];
        $verify = self::PATH.'/verify';
        $originalBrowser = $this->browserCookies;

        $this->browserCookies = [];
        $this->bootstrapBrowser();
        $this->browser('POST', $verify, $payload)->assertUnauthorized();
        $this->browserCookies = $originalBrowser;

        $this->browser('POST', $verify, $payload, csrf: false)->assertStatus(419);
        $this->browser('POST', $verify, $payload + ['verified' => true])->assertUnprocessable();
        $this->browser('POST', $verify, $payload)->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        $grantReference = $this->app->make('session')->driver()->get('_identity_social_registration.mailbox_grant');
        self::assertTrue(is_string($grantReference) && preg_match('/\A[a-f0-9]{64}\z/', $grantReference) === 1);
        self::assertFalse(hash_equals($token, $grantReference));
        $this->browser('POST', $verify, $payload)->assertUnauthorized();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(0, User::count());
    }

    public function test_expired_challenge_and_a_replaced_provider_identity_cannot_confirm(): void
    {
        $this->startPendingRegistration();
        $this->browser('POST', self::PATH, ['email' => 'selected@example.test'])->assertStatus(202);
        $payload = ['token' => $this->deliveredToken()];
        $verify = self::PATH.'/verify';

        Date::setTestNow(Date::now()->addSeconds(600));
        try {
            $this->browser('POST', $verify, $payload)->assertUnauthorized();
        } finally {
            Date::setTestNow();
        }

        $this->startPendingRegistration();
        $this->browser('POST', $verify, $payload)->assertUnauthorized();
        self::assertSame(0, User::count());
    }

    public function test_separate_mailbox_proof_completes_passwordless_signup_and_rotates_guest_session(): void
    {
        $email = 'selected@example.test';
        $this->confirmMailbox($email);
        $guest = $this->browserCookies;

        $this->browser('GET', self::REGISTRATION)->assertOk()
            ->assertJsonPath('data.email', $email)->assertJsonPath('data.email_verified', true);
        $account = $this->browser('POST', self::REGISTRATION, $this->profile($email))->assertCreated();
        $id = $account->json('data.id');
        $this->browser('GET', '/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.email_verified', true);
        self::assertNull(User::findOrFail($id)->password);

        $this->browserCookies = $guest;
        $this->bootstrapBrowser();
        $this->browser('GET', self::REGISTRATION)->assertUnauthorized();
        self::assertSame(1, User::count());
    }

    public function test_revoked_grant_cannot_authorize_registration(): void
    {
        $email = 'selected@example.test';
        $this->confirmMailbox($email);
        [$context, $proof] = $this->contexts[0];
        $this->app->make(EnrollmentChallenges::class)->forget($context, $proof);

        $this->browser('GET', self::REGISTRATION)->assertOk()->assertJsonPath('data.email_verified', false);
        $this->browser('POST', self::REGISTRATION, $this->profile($email))->assertUnprocessable();
        self::assertSame(0, User::count());
    }

    public function test_verified_mailbox_cannot_merge_an_existing_account(): void
    {
        $existing = User::factory()->create(['email' => 'selected@example.test']);
        $this->confirmMailbox($existing->email);

        $this->browser('POST', self::REGISTRATION, $this->profile($existing->email))->assertConflict();
        self::assertSame(1, User::count());
        self::assertSame(0, SocialAccount::count());
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_cancellation_revokes_mailbox_grant_and_invalidates_guest_session(): void
    {
        $email = 'selected@example.test';
        $this->confirmMailbox($email);
        $guest = $this->browserCookies;
        $sessionId = $this->app->make('session')->driver()->getId();

        $this->browser('DELETE', self::REGISTRATION, ['user_id' => 1])->assertUnprocessable();
        $this->browser('DELETE', self::REGISTRATION, csrf: false)->assertStatus(419);
        $this->browser('DELETE', self::REGISTRATION)->assertNoContent();
        self::assertNotSame($sessionId, $this->app->make('session')->driver()->getId());
        $this->browser('GET', self::REGISTRATION)->assertUnauthorized();
        $this->browser('DELETE', self::REGISTRATION)->assertNoContent();

        $this->browserCookies = $guest;
        $this->bootstrapBrowser();
        $this->browser('POST', self::REGISTRATION, $this->profile($email))->assertUnauthorized();
        self::assertSame(0, User::count());
    }

    public function test_mailbox_enrollment_can_transition_to_local_credentials_and_restore_the_account(): void
    {
        $email = 'lifecycle@example.test';
        $this->confirmMailbox($email);
        $created = $this->browser('POST', self::REGISTRATION, $this->profile($email))->assertCreated();
        $actor = $created->json('data.id');

        $authorization = $this->browser('POST', '/api/v1/auth/social/facebook/confirmation')->assertOk();
        parse_str(parse_url($authorization->json('data.authorization_url'), PHP_URL_QUERY), $query);
        $callback = http_build_query(['state' => $query['state'], 'code' => bin2hex(random_bytes(16))]);
        $this->browser('GET', '/api/v1/auth/social/facebook/callback?'.$callback)->assertRedirect('/settings/security');

        $password = bin2hex(random_bytes(24));
        $this->browser('POST', '/api/v1/auth/password', [
            'password' => $password, 'password_confirmation' => $password,
        ])->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->loginWith($email, $password);
        $social = SocialAccount::firstOrFail();
        $this->browser('DELETE', '/api/v1/users/me/social-accounts/'.$social->id)->assertNoContent();
        $this->browser('PATCH', '/api/v1/users/me', ['name' => 'Updated Person', 'birthday' => '1995-05-20'])->assertNoContent();

        $updatedEmail = 'updated@example.test';
        $this->browser('PUT', '/api/v1/users/me/email', ['email' => $updatedEmail])->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->loginWith($updatedEmail, $password);
        $user = User::findOrFail($actor);
        self::assertNull($user->email_verified_at);
        $signed = URL::temporarySignedRoute('identity.email.verify', now()->addMinutes(5), [
            'id' => $actor, 'hash' => sha1($user->email),
        ]);
        $verification = parse_url($signed);
        $this->browser('GET', $verification['path'].'?'.$verification['query'])->assertNoContent();
        $this->browser('DELETE', '/api/v1/users/me')->assertNoContent();
        self::assertTrue($user->fresh()->trashed());
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();

        $token = $this->app->make(RestorationTokenRepository::class)->create($user->fresh());
        $nextPassword = bin2hex(random_bytes(24));
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/account/restore', [
            'email' => $updatedEmail, 'token' => $token, 'password' => $nextPassword, 'password_confirmation' => $nextPassword,
        ])->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $updatedEmail, 'password' => $nextPassword])->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.id', $actor)->assertJsonPath('data.email_verified', true);
        self::assertSame(1, User::withTrashed()->count());
        self::assertSame(0, SocialAccount::count());
        self::assertSame('1995-05-20', $user->fresh()->birthday->format('Y-m-d'));
    }

    private function confirmMailbox(string $email): void
    {
        $this->startPendingRegistration();
        $this->browser('POST', self::PATH, ['email' => $email])->assertStatus(202);
        $this->browser('POST', self::PATH.'/verify', ['token' => $this->deliveredToken()])->assertNoContent();
    }

    private function profile(string $email): array
    {
        return ['name' => 'Selected Person', 'username' => 'selected_person', 'email' => $email];
    }

    private function loginWith(string $email, string $password): void
    {
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password])->assertNoContent();
    }

    private function startPendingRegistration(): void
    {
        $this->provider->identity = SocialIdentity::fromProvider(SocialProvider::Facebook, bin2hex(random_bytes(12)), null, false);
        $this->bootstrapBrowser();
        $authorization = $this->browser('POST', '/api/v1/auth/social/facebook/authorization')->assertOk();
        parse_str(parse_url($authorization->json('data.authorization_url'), PHP_URL_QUERY), $query);
        $callback = http_build_query(['state' => $query['state'], 'code' => bin2hex(random_bytes(16))]);
        $this->browser('GET', '/api/v1/auth/social/facebook/callback?'.$callback)->assertRedirect('/auth/social/complete');

        $session = $this->app->make('session')->driver();
        $proof = $session->get('_identity_social_registration');
        $this->contexts[] = [new OAuthContext($session->getId(), null), new SocialRegistrationProof(
            $proof['provider'], $proof['subject'], $proof['email'], $proof['verified'], $proof['issued_at'],
        )];
    }

    private function deliveredToken(): string
    {
        $notice = Mail::sent(MailboxVerificationNotice::class)->last();
        self::assertInstanceOf(MailboxVerificationNotice::class, $notice);
        self::assertSame(1, preg_match('/#token=([a-f0-9]{64})/', $notice->render(), $matches));

        return $matches[1];
    }
}
