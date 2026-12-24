<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\BeginOAuth;
use App\Modules\Identity\Application\CompleteOAuth;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\OAuthConfirmationRequired;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Domain\OAuthPurpose;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;
use Tests\Support\FakeOAuthProvider;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class SocialFlowTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';

    private FakeOAuthProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        Date::setTestNow(Date::now()->startOfSecond());
        $this->provider = new FakeOAuthProvider();
        $this->provider->identity = SocialIdentity::fromProvider(SocialProvider::Google, 'external-identity', null, false);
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
            Date::setTestNow();
            parent::tearDown();
        }
    }

    public function test_consumes_state_before_exchange_and_resolves_only_the_existing_binding(): void
    {
        $user = User::factory()->create();
        $method = $this->link($user);
        $context = $this->guest();
        $state = $this->begin($context, OAuthPurpose::Login);

        $this->provider->duringExchange = function () use ($context, $state): void {
            $this->assertThrows(fn () => $this->complete($context, $state), OAuthDenied::class);
        };
        $result = $this->complete($context, $state);
        self::assertSame($user->id, $result->actorId);
        self::assertSame($method->id, $result->methodId);
        self::assertNull($result->registrationIdentity());
        self::assertTrue($this->provider->exchangedUsingIssuedVerifier);
        self::assertSame(1, $this->provider->exchanges);
    }

    public function test_unknown_subject_with_a_matching_email_stays_pending_registration(): void
    {
        $user = User::factory()->create();
        $context = $this->guest();
        $this->provider->identity = SocialIdentity::fromProvider(SocialProvider::Google, 'unknown-subject', $user->email, true);

        $result = $this->complete($context, $this->begin($context, OAuthPurpose::Login));
        self::assertNull($result->actorId);
        self::assertNull($result->methodId);
        self::assertSame('unknown-subject', $result->registrationIdentity()?->subject());
        self::assertSame(1, User::query()->count());
        self::assertSame(0, SocialAccount::query()->count());
    }

    public function test_bound_identity_of_a_deleted_account_cannot_sign_in_or_begin_registration(): void
    {
        $user = User::factory()->create();
        $method = $this->link($user);
        $user->delete();
        $context = $this->guest();
        $state = $this->begin($context, OAuthPurpose::Login);
        $this->assertThrows(fn () => $this->complete($context, $state), OAuthDenied::class);
        self::assertSame($user->id, $method->fresh()->user_id);
    }

    public function test_wrong_session_or_provider_preserves_the_legitimate_state(): void
    {
        $context = $this->guest();
        $state = $this->begin($context, OAuthPurpose::Login);
        $this->assertThrows(fn () => $this->complete($this->guest(), $state), OAuthDenied::class);
        $this->assertThrows(fn () => $this->complete($context, $state, provider: SocialProvider::X), OAuthDenied::class);
        self::assertSame(0, $this->provider->exchanges);
        self::assertNotNull($this->complete($context, $state)->registrationIdentity());
    }

    #[DataProvider('invalidCodes')]
    public function test_cancelled_or_invalid_code_consumes_state_without_provider_exchange(?string $code): void
    {
        $context = $this->guest();
        $state = $this->begin($context, OAuthPurpose::Login);
        $this->assertThrows(fn () => $this->complete($context, $state, $code), OAuthDenied::class);
        $this->assertThrows(fn () => $this->complete($context, $state), OAuthDenied::class);
        self::assertSame(0, $this->provider->exchanges);
    }

    public static function invalidCodes(): iterable
    {
        yield 'cancelled' => [null];
        yield 'empty' => [''];
        yield 'invalid shape' => ["bad\ncode"];
    }

    public function test_provider_outage_consumes_the_state_without_account_side_effects(): void
    {
        $context = $this->guest();
        $state = $this->begin($context, OAuthPurpose::Login);
        $this->provider->unavailable = true;
        $this->assertThrows(fn () => $this->complete($context, $state), OAuthUnavailable::class);
        $this->provider->unavailable = false;
        $this->assertThrows(fn () => $this->complete($context, $state), OAuthDenied::class);
        self::assertSame(1, $this->provider->exchanges);
        self::assertSame(0, User::query()->count());
    }

    public function test_rejects_an_identity_returned_for_a_different_provider(): void
    {
        $context = $this->guest();
        $state = $this->begin($context, OAuthPurpose::Login, SocialProvider::Facebook);
        $this->assertThrows(fn () => $this->complete($context, $state, provider: SocialProvider::Facebook), OAuthDenied::class);
        self::assertSame(1, $this->provider->exchanges);
        self::assertSame(0, SocialAccount::query()->count());
    }

    public function test_link_requires_recent_authentication_and_reuses_the_existing_linker(): void
    {
        $user = User::factory()->create();
        $now = Date::now()->getTimestamp();
        $context = $this->actor($user, $now);
        $this->assertThrows(fn () => $this->begin(new OAuthContext($context->sessionId(), $user->id), OAuthPurpose::Link),
            OAuthConfirmationRequired::class);
        $this->assertThrows(fn () => $this->begin(new OAuthContext($context->sessionId(), $user->id, $now + 1), OAuthPurpose::Link),
            OAuthConfirmationRequired::class);
        $this->assertThrows(fn () => $this->begin($context, OAuthPurpose::Login), OAuthDenied::class);
        $this->assertThrows(fn () => $this->begin($this->guest(), OAuthPurpose::Link), OAuthDenied::class);
        self::assertSame([], $this->provider->authorizations);

        $result = $this->complete($context, $this->begin($context, OAuthPurpose::Link));
        self::assertSame(OAuthPurpose::Link, $result->purpose);
        self::assertSame($user->id, SocialAccount::query()->findOrFail($result->methodId)->user_id);
    }

    #[DataProvider('confirmationExpiryCases')]
    public function test_expiring_confirmation_blocks_linking_before_or_during_exchange(bool $duringExchange): void
    {
        $start = Date::now()->toImmutable();
        $context = $this->actor(User::factory()->create(), $start->getTimestamp() - 899);
        $state = $this->begin($context, OAuthPurpose::Link);
        if ($duringExchange) {
            $this->provider->duringExchange = static fn () => Date::setTestNow($start->addSecond());
        } else {
            Date::setTestNow($start->addSecond());
        }
        $this->assertThrows(fn () => $this->complete($context, $state), OAuthConfirmationRequired::class);
        self::assertSame($duringExchange ? 1 : 0, $this->provider->exchanges);
        self::assertSame(0, SocialAccount::query()->count());
        $this->assertThrows(fn () => $this->complete($context, $state), OAuthDenied::class);
    }

    public static function confirmationExpiryCases(): iterable
    {
        yield 'before exchange' => [false];
        yield 'during exchange' => [true];
    }

    public function test_a_session_revoked_during_the_provider_exchange_cannot_link(): void
    {
        $context = $this->actor(User::factory()->create(), Date::now()->getTimestamp());
        $state = $this->begin($context, OAuthPurpose::Link);
        $this->provider->duringExchange = fn () => $this->database->connection()
            ->table('sessions')->where('id', $context->sessionId())->delete();
        $this->assertThrows(fn () => $this->complete($context, $state), InactiveSession::class);
        self::assertSame(0, SocialAccount::query()->count());
    }

    public function test_confirmation_accepts_only_a_method_linked_to_the_current_actor(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $method = $this->link($user);
        $otherContext = $this->actor($other, null);
        $this->assertThrows(fn () => $this->complete($otherContext, $this->begin($otherContext, OAuthPurpose::Confirm)), OAuthDenied::class);

        $context = $this->actor($user, null);
        $result = $this->complete($context, $this->begin($context, OAuthPurpose::Confirm));
        self::assertSame(OAuthPurpose::Confirm, $result->purpose);
        self::assertSame($user->id, $result->actorId);
        self::assertSame($method->id, $result->methodId);
        self::assertSame(1, SocialAccount::query()->count());
    }

    private function begin(OAuthContext $context, OAuthPurpose $purpose, SocialProvider $provider = SocialProvider::Google): string
    {
        return $this->app->make(BeginOAuth::class)->handle($context, $provider, $purpose)->state();
    }

    private function complete(OAuthContext $context, string $state, ?string $code = 'synthetic-code',
        SocialProvider $provider = SocialProvider::Google): \App\Modules\Identity\Application\OAuthResult
    {
        return $this->app->make(CompleteOAuth::class)->handle($context, $provider, $state, $code);
    }

    private function guest(): OAuthContext
    {
        return new OAuthContext(bin2hex(random_bytes(20)), null);
    }

    private function actor(User $user, ?int $confirmedAt): OAuthContext
    {
        $session = bin2hex(random_bytes(20));
        $this->database->connection()->table('sessions')->insert([
            'id' => $session,
            'user_id' => $user->id,
            'payload' => base64_encode(serialize([])),
            'last_activity' => Date::now()->getTimestamp(),
        ]);

        return new OAuthContext($session, $user->id, $confirmedAt);
    }

    private function link(User $user): SocialAccount
    {
        return SocialAccount::factory()->forUser($user->id)->create([
            'provider' => 'google',
            'provider_user_id' => 'external-identity',
        ]);
    }
}
