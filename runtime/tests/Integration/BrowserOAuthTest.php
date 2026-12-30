<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\BrowserTestCase;
use Tests\Support\FakeOAuthProvider;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[CoversDirectoryRecursively(__DIR__.'/../../app/Shared/Http')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class BrowserOAuthTest extends BrowserTestCase
{
    private const string LOGIN = '/api/v1/auth/social/google/authorization';
    private const string CALLBACK = '/api/v1/auth/social/google/callback';
    private const string LINK = '/api/v1/users/me/social-accounts/google/authorization';
    private const string CONFIRM = '/api/v1/auth/social/google/confirmation';

    private FakeOAuthProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = new FakeOAuthProvider();
        $this->provider->identity = SocialIdentity::fromProvider(SocialProvider::Google, 'external-subject', 'user@example.test', true);
        $this->app->instance(OAuthProvider::class, $this->provider);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->provider)) {
                foreach ($this->provider->authorizations as $authorization) {
                    Redis::connection('cache')->del('identity:oauth:'.hash_hmac('sha256', $authorization->state(), config('app.key')));
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_social_login_rotates_the_session_and_consumes_state_once(): void
    {
        $user = $this->linkedUser();
        $this->bootstrapBrowser();
        $state = $this->start();
        $guestCookies = $this->browserCookies;
        $guestId = $this->app->make('session')->driver()->getId();
        $cookie = $this->browserCookies['XSRF-TOKEN'];

        $this->followOAuthCallback($state, [
            'HTTP_ORIGIN' => null, 'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document',
        ])->assertStatus(303)->assertRedirect('/auth/complete')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')->assertContent('');
        self::assertNotSame($guestId, $this->app->make('session')->driver()->getId());
        $this->browser('POST', self::LOGIN, server: ['HTTP_X_XSRF_TOKEN' => urldecode($cookie)])->assertStatus(419);
        $this->browser('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->followOAuthCallback($state)->assertUnauthorized()->assertHeader('Referrer-Policy', 'no-referrer');
        self::assertSame(1, $this->provider->exchanges);

        $this->browserCookies = $guestCookies;
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_pending_oauth_state_cannot_survive_guest_cancellation(): void
    {
        $this->linkedUser();
        $this->bootstrapBrowser();
        $state = $this->start();
        $guestCookies = $this->browserCookies;
        $this->browser('DELETE', '/api/v1/auth/social/registration')->assertNoContent();
        $this->followOAuthCallback($state)->assertUnauthorized();
        $this->browserCookies = $guestCookies;
        $this->followOAuthCallback($state)->assertUnauthorized();
        self::assertSame(0, $this->provider->exchanges);
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_link_requires_session_csrf_and_recent_authentication(): void
    {
        $this->bootstrapBrowser();
        $this->browser('POST', self::LINK)->assertUnauthorized();
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['password' => $password]);
        $this->browser('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertNoContent();

        $this->browser('POST', self::LINK, ['provider_user_id' => 'forged'])->assertUnprocessable();
        $this->browser('POST', self::LINK, ['return_to' => 'https://untrusted.example.test'])->assertUnprocessable();
        $this->browser('POST', self::LINK.'?actor_id=7')->assertStatus(400);
        $this->browser('POST', self::LINK, csrf: false)->assertStatus(419);
        $this->browser('POST', self::LINK, server: ['HTTP_ORIGIN' => 'https://untrusted.example.test'])->assertForbidden();
        $this->followOAuthCallback($this->start(self::LINK))->assertRedirect('/settings/security');
        self::assertSame($user->id, SocialAccount::query()->sole()->user_id);

        Date::setTestNow(Date::now()->addMinutes(16));
        try {
            $this->browser('POST', self::LINK)->assertStatus(423);
        } finally {
            Date::setTestNow();
        }
    }

    public function test_social_confirmation_uses_the_existing_method_and_protects_the_last_login_method(): void
    {
        $user = $this->signIn();
        $method = SocialAccount::query()->sole();
        $remove = '/api/v1/users/me/social-accounts/'.$method->id;
        $this->browser('DELETE', $remove)->assertStatus(423);
        $this->followOAuthCallback($this->start(self::CONFIRM))->assertRedirect('/settings/security');
        $this->browser('DELETE', $remove)->assertStatus(409);
        $this->browser('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_linking_a_method_owned_by_another_account_reports_a_conflict(): void
    {
        $owner = $this->linkedUser();
        $password = bin2hex(random_bytes(24));
        $actor = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $actor->email, 'password' => $password])->assertNoContent();

        $this->followOAuthCallback($this->start(self::LINK))->assertStatus(409);
        $this->followOAuthCallback($this->start(self::LINK), ['HTTP_ACCEPT' => 'text/html'])
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=conflict');
        self::assertSame($owner->id, SocialAccount::query()->sole()->user_id);
        $this->browser('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $actor->id);
    }

    public function test_unknown_subject_leaves_an_explicit_registration_proof_without_signing_in(): void
    {
        $user = User::factory()->create();
        $this->provider->identity = SocialIdentity::fromProvider(SocialProvider::Google, 'unknown-subject', $user->email, true);
        $this->bootstrapBrowser();
        $this->followOAuthCallback($this->start())->assertStatus(303)->assertRedirect('/auth/social/complete')->assertContent('');
        $proof = $this->app->make('session')->driver()->get('_identity_social_registration');
        self::assertSame('unknown-subject', $proof['subject']);
        self::assertTrue($proof['verified']);
        self::assertSame($user->email, $proof['email']);
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(0, SocialAccount::query()->count());
        self::assertSame(1, User::query()->count());
    }

    public function test_invalid_and_cancelled_callbacks_preserve_privacy_and_never_exchange_a_code(): void
    {
        $this->bootstrapBrowser();
        $state = $this->start();
        $valid = http_build_query(['state' => $state, 'code' => 'synthetic-code']);
        $this->browser('HEAD', self::CALLBACK.'?'.$valid)->assertStatus(405)->assertHeader('Allow', 'GET');
        $this->browser('GET', self::CALLBACK.'?'.$valid.'&state='.str_repeat('x', 48))
            ->assertStatus(400)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->browser('GET', self::CALLBACK.'?'.$valid.'&%20state='.str_repeat('x', 48))->assertStatus(400);
        $this->browser('GET', self::CALLBACK.'?'.$valid.'&error=access_denied')->assertStatus(400);
        $this->browser('GET', self::CALLBACK.'?state[]='.$state.'&code=synthetic-code')->assertUnprocessable();
        $this->followOAuthCallback($state, [
            'HTTP_ORIGIN' => null, 'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty',
        ])->assertForbidden()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->browser('GET', '/api/v1/auth/me', server: [
            'HTTP_ORIGIN' => null, 'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document',
        ])->assertForbidden();
        $cancel = http_build_query(['state' => $state, 'error' => 'access_denied', 'error_description' => 'provider-detail']);
        $failure = $this->browser('GET', self::CALLBACK.'?'.$cancel)->assertUnauthorized()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
        self::assertStringNotContainsString('provider-detail', $failure->getContent());
        $this->followOAuthCallback($state)->assertUnauthorized();
        self::assertSame(0, $this->provider->exchanges);
    }

    public function testCancelledBrowserCallbackReturnsToTheApplication(): void
    {
        $this->bootstrapBrowser();
        $state = $this->start();
        $cancel = http_build_query([
            'state' => $state,
            'error' => 'access_denied',
            'error_description' => 'synthetic-provider-message',
        ]);
        $navigation = [
            'HTTP_ORIGIN' => null,
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_SEC_FETCH_MODE' => 'navigate',
            'HTTP_SEC_FETCH_DEST' => 'document',
        ];
        $this->browser('GET', self::CALLBACK.'?'.$cancel, server: $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=cancelled')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertContent('');
        $this->followOAuthCallback($state, $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=invalid');
        self::assertSame(0, $this->provider->exchanges);
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function testBrowserCallbackReportsInvalidAndUnavailableResults(): void
    {
        $this->bootstrapBrowser();
        $navigation = ['HTTP_ACCEPT' => 'text/html', 'HTTP_ORIGIN' => null];
        $this->browser('GET', self::CALLBACK, server: $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=invalid');

        $reportedOutage = http_build_query(['state' => $this->start(), 'error' => 'temporarily_unavailable']);
        $this->browser('GET', self::CALLBACK.'?'.$reportedOutage, server: $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=unavailable');
        $reportedFailure = http_build_query(['state' => $this->start(), 'error' => 'server_error']);
        $this->browser('GET', self::CALLBACK.'?'.$reportedFailure)->assertUnauthorized();

        $state = $this->start();
        $this->followOAuthCallback($state, ['HTTP_SEC_PURPOSE' => 'prefetch'])->assertStatus(405);
        self::assertSame(0, $this->provider->exchanges);
        $this->provider->unavailable = true;
        $this->followOAuthCallback($state, $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=unavailable')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertContent('');
        $this->followOAuthCallback($state, $navigation)
            ->assertStatus(303)->assertHeader('Location', '/auth/complete?result=invalid');
    }

    public function testCancelledLinkReturnsToSettingsWithoutChangingTheAccount(): void
    {
        $password = bin2hex(random_bytes(24));
        $actor = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['login' => $actor->email, 'password' => $password])->assertNoContent();
        $state = $this->start(self::LINK);
        $cancel = http_build_query(['state' => $state, 'error' => 'access_denied']);
        $this->browser('GET', self::CALLBACK.'?'.$cancel, server: ['HTTP_ACCEPT' => 'text/html'])
            ->assertStatus(303)->assertHeader('Location', '/settings/security?result=cancelled');
        self::assertSame(0, $this->provider->exchanges);
        self::assertSame(0, SocialAccount::query()->count());
        $this->browser('GET', '/api/v1/auth/me')->assertJsonPath('data.id', $actor->id);
    }

    public function test_disabled_provider_and_throttled_start_fail_closed(): void
    {
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/social/github/authorization')->assertNotFound();
        $this->app->forgetInstance(OAuthProvider::class);
        $this->browser('POST', self::LOGIN)->assertStatus(503);
        $this->app->instance(OAuthProvider::class, $this->provider);

        $this->linkedUser();
        $this->followOAuthCallback($this->start())->assertRedirect('/auth/complete');
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->start(self::CONFIRM);
        }
        $this->browser('POST', self::CONFIRM)->assertStatus(429)->assertHeader('Retry-After');
        self::assertCount(11, $this->provider->authorizations);
    }

    public function test_method_removed_before_callback_response_cannot_leave_an_authenticated_session(): void
    {
        $this->linkedUser();
        $this->bootstrapBrowser();
        $state = $this->start();
        $this->app->instance('test.oauth.remove-method', new class {
            public function handle(Request $request, Closure $next): Response
            {
                $response = $next($request);
                DB::table('social_accounts')->delete();
                return $response;
            }
        });
        $this->app->make('router')->getRoutes()->getByName('identity.social.callback')->middleware('test.oauth.remove-method');

        $this->followOAuthCallback($state)->assertUnauthorized();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(0, $this->database->connection()->table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_method_removed_after_login_invalidates_the_session_on_its_next_request(): void
    {
        $this->signIn();
        SocialAccount::query()->sole()->delete();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(0, $this->database->connection()->table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_local_password_confirmation_allows_unlinking_the_social_method_and_retaining_the_session(): void
    {
        $password = bin2hex(random_bytes(24));
        $user = $this->signIn($password);
        $this->browser('POST', '/api/v1/auth/password/confirm', ['password' => $password])->assertNoContent();
        $this->browser('DELETE', '/api/v1/users/me/social-accounts/'.SocialAccount::query()->sole()->id)->assertNoContent();
        $this->browser('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    private function linkedUser(#[\SensitiveParameter] ?string $password = null): User
    {
        $user = User::factory()->create(['password' => $password]);
        SocialAccount::factory()->forUser($user->id)->create(['provider' => 'google', 'provider_user_id' => 'external-subject']);
        return $user;
    }

    private function signIn(#[\SensitiveParameter] ?string $password = null): User
    {
        $user = $this->linkedUser($password);
        $this->bootstrapBrowser();
        $this->followOAuthCallback($this->start())->assertRedirect('/auth/complete');
        return $user;
    }

    private function start(string $path = self::LOGIN): string
    {
        $response = $this->browser('POST', $path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        parse_str(parse_url($response->json('data.authorization_url'), PHP_URL_QUERY), $query);
        self::assertSame(['data' => ['authorization_url' => $response->json('data.authorization_url')]], $response->json());
        return $query['state'];
    }

    private function followOAuthCallback(#[\SensitiveParameter] string $state, array $server = []): TestResponse
    {
        $query = http_build_query(['state' => $state, 'code' => bin2hex(random_bytes(16))]);
        return $this->browser('GET', self::CALLBACK.'?'.$query, server: $server);
    }
}
