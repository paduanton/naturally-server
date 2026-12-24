<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\Persistence\SocialAccount;
use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
use Tests\Support\FakeOAuthProvider;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class OAuthCallbackBoundaryTest extends BrowserTestCase
{
    #[DataProvider('ambiguousResponses')]
    public function testInvalidRawResponseCannotConsumeStateOrReachTheProvider(string $template, int $status): void
    {
        $user = User::factory()->socialOnly()->create();
        $account = new SocialAccount();
        $account->forceFill([
            'user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'callback-subject',
        ])->save();
        $provider = new FakeOAuthProvider();
        $provider->identity = SocialIdentity::fromProvider(SocialProvider::Google, 'callback-subject', $user->email, true);
        $this->app->instance(OAuthProvider::class, $provider);
        $this->bootstrapBrowser();
        $response = $this->browser('POST', '/api/v1/auth/social/google/authorization')->assertOk();
        parse_str(parse_url($response->json('data.authorization_url'), PHP_URL_QUERY), $authorization);
        $state = $authorization['state'];
        $query = str_replace('{state}', $state, $template);
        $this->browser('GET', '/api/v1/auth/social/google/callback?'.$query)->assertStatus($status);
        self::assertSame(0, $provider->exchanges);
        $this->browser('GET', '/api/v1/auth/me')->assertUnauthorized();
        $this->browser('GET', '/api/v1/auth/social/google/callback?'.http_build_query([
            'state' => $state, 'code' => bin2hex(random_bytes(16)),
        ]))->assertRedirect('/auth/complete');
        self::assertSame(1, $provider->exchanges);
    }

    public static function ambiguousResponses(): array
    {
        return [
            'duplicate state' => ['state={state}&state={state}&code=opaque', 400],
            'encoded duplicate state' => ['state={state}&%73tate={state}&code=opaque', 400],
            'duplicate code' => ['state={state}&code=first&code=second', 400],
            'scalar after array' => ['state[]={state}&state={state}&code=opaque', 400],
            'state with leading space' => ['state=%20{state}&code=opaque', 422],
            'code with a control byte' => ['state={state}&code=opaque%0A', 422],
        ];
    }
}
