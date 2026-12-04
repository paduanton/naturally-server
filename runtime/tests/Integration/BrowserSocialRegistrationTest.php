<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
use Tests\Support\FakeOAuthProvider;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[CoversDirectoryRecursively(__DIR__.'/../../app/Shared/Http')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class BrowserSocialRegistrationTest extends BrowserTestCase
{
    private const string PATH = '/api/v1/auth/social/registration';
    private const string EMAIL = 'new-user@gmail.com';
    private const string SUBJECT = 'private-provider-subject';

    private FakeOAuthProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = new FakeOAuthProvider();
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

    public function test_pending_registration_is_private_to_the_initiating_browser(): void
    {
        $this->pending();
        $originalCookies = $this->browserCookies;
        $shown = $this->browser('GET', self::PATH)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => ['provider' => 'google', 'email' => self::EMAIL, 'email_verified' => true]]);
        self::assertStringNotContainsString(self::SUBJECT, $shown->getContent());

        $this->browserCookies = [];
        $unavailable = $this->browser('GET', self::PATH)->assertUnauthorized();
        self::assertStringContainsString('no-store', $unavailable->headers->get('Cache-Control') ?? '');
        $this->browserCookies = $originalCookies;
        $this->browser('GET', self::PATH.'?provider=google')->assertBadRequest();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_completion_creates_and_signs_in_a_passwordless_account_with_a_rotated_session(): void
    {
        $this->pending();
        $guest = $this->browserCookies;
        $guestId = $this->app->make('session')->driver()->getId();
        $created = $this->browser('POST', self::PATH, $this->profile())->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');

        $user = User::query()->sole();
        self::assertNull($user->password);
        self::assertSame($user->id, SocialAccount::query()->sole()->user_id);
        $created->assertExactJson(['data' => ['id' => $user->id]]);
        self::assertNotSame($guestId, $this->app->make('session')->driver()->getId());
        self::assertNull($this->app->make('session')->driver()->get('_identity_social_registration'));

        $this->browser('POST', self::PATH, $this->profile(), [
            'HTTP_X_XSRF_TOKEN' => urldecode($guest['XSRF-TOKEN']),
        ])->assertStatus(419);
        $this->browser('POST', self::PATH, $this->profile())->assertConflict();
        $this->browser('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->browserCookies = $guest;
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->browser('GET', self::PATH)->assertUnauthorized();
        self::assertSame(1, User::query()->count());
    }

    public function test_transport_rejects_missing_csrf_foreign_origin_and_unexpected_fields(): void
    {
        $this->pending();
        $this->browser('POST', self::PATH, $this->profile(), csrf: false)->assertStatus(419);
        $this->browser('POST', self::PATH, $this->profile(), ['HTTP_ORIGIN' => 'https://other.example.test'])->assertForbidden();
        $this->browser('POST', self::PATH, $this->profile() + ['subject' => self::SUBJECT])->assertUnprocessable();
        $this->browser('POST', self::PATH, $this->profile() + ['password' => 'unused'])->assertUnprocessable();
        $this->browser('POST', self::PATH, $this->profile(), ['CONTENT_TYPE' => 'text/plain'])->assertUnsupportedMediaType();
        self::assertSame(0, User::query()->count());
        self::assertSame(0, SocialAccount::query()->count());
    }

    public function test_unverified_or_changed_mailbox_cannot_complete_registration(): void
    {
        $this->pending(false);
        $this->browser('GET', self::PATH)->assertOk()->assertJsonPath('data.email_verified', false);
        $this->browser('POST', self::PATH, $this->profile())->assertUnprocessable();
        self::assertSame(0, User::query()->count());

        $this->pending();
        $this->browser('POST', self::PATH, array_replace($this->profile(), ['email' => 'other@example.test']))->assertUnprocessable();
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        self::assertSame(0, User::query()->count());
        self::assertSame(0, SocialAccount::query()->count());
    }

    public function test_malformed_and_oversized_bodies_are_rejected(): void
    {
        $this->pending();
        $headers = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'https://naturally.test',
            'REMOTE_ADDR' => $this->browserIp,
            'HTTP_X_XSRF_TOKEN' => urldecode($this->browserCookies['XSRF-TOKEN']),
        ];
        $target = 'https://naturally.test'.self::PATH;
        $this->call('POST', $target, [], $this->browserCookies, [], $headers, '{')
            ->assertBadRequest();
        $this->call('POST', $target, [], $this->browserCookies, [], $headers, json_encode(['name' => str_repeat('a', 8192)], JSON_THROW_ON_ERROR))
            ->assertStatus(413);
        self::assertSame(0, User::query()->count());
    }

    public function test_existing_mailbox_returns_a_conflict_without_linking_or_authenticating(): void
    {
        $owner = $this->createUserId();
        User::query()->whereKey($owner)->update(['email' => self::EMAIL]);
        $this->pending();
        $response = $this->browser('POST', self::PATH, $this->profile())->assertConflict();
        self::assertStringNotContainsString(self::SUBJECT, $response->getContent());
        self::assertSame($owner, User::query()->sole()->id);
        self::assertSame(0, SocialAccount::query()->count());
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    #[DataProvider('staleProofs')]
    public function test_stale_or_malformed_pending_proof_is_rejected(array $override): void
    {
        $this->pending();
        $session = $this->app->make('session')->driver();
        $proof = $session->get('_identity_social_registration');
        $session->put('_identity_social_registration', array_replace($proof, $override));
        $session->save();

        $this->browser('GET', self::PATH)->assertUnauthorized();
        $this->browser('POST', self::PATH, $this->profile())->assertUnauthorized();
        self::assertSame(0, User::query()->count());
        self::assertSame(0, SocialAccount::query()->count());
    }

    public static function staleProofs(): iterable
    {
        yield 'legacy format' => [['version' => null]];
        yield 'expiry' => [['issued_at' => 1]];
        yield 'malformed timestamp' => [['issued_at' => '1']];
        yield 'malformed provider subject' => [['subject' => []]];
        yield 'invalid provider subject' => [['subject' => ' padded-subject ']];
    }

    private function pending(bool $verified = true): void
    {
        $this->provider->identity = SocialIdentity::fromProvider(SocialProvider::Google, self::SUBJECT, self::EMAIL, $verified);
        $this->bootstrapBrowser();
        $authorization = $this->browser('POST', '/api/v1/auth/social/google/authorization')->assertOk()->json('data.authorization_url');
        parse_str(parse_url($authorization, PHP_URL_QUERY), $query);
        $callback = '/api/v1/auth/social/google/callback?'.http_build_query(['state' => $query['state'], 'code' => 'synthetic-code']);
        $this->browser('GET', $callback)->assertStatus(303)->assertRedirect('/auth/social/complete');
    }

    private function profile(): array
    {
        return ['name' => 'New Person', 'username' => 'social_new', 'email' => self::EMAIL];
    }
}
