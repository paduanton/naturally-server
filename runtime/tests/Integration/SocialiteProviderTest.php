<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\OAuthAuthorization;
use App\Modules\Identity\Application\OAuthCallbackProof;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Domain\OAuthState;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\OAuth\FacebookAuthorizationCode;
use App\Modules\Identity\Infrastructure\OAuth\GoogleAuthorizationCode;
use App\Modules\Identity\Infrastructure\OAuth\XAuthorizationCode;
use App\Modules\Identity\Infrastructure\SocialiteOAuthProvider;
use App\Shared\Infrastructure\RuntimeConfiguration;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SocialiteOAuthProvider::class)]
#[CoversClass(GoogleAuthorizationCode::class)]
#[CoversClass(FacebookAuthorizationCode::class)]
#[CoversClass(XAuthorizationCode::class)]
#[CoversClass(OAuthAuthorization::class)]
#[CoversClass(OAuthCallbackProof::class)]
#[UsesClass(OAuthState::class)]
#[UsesClass(RuntimeConfiguration::class)]
#[\PHPUnit\Framework\Attributes\UsesDirectoryRecursively(__DIR__.'/../../app/Modules/Identity/Domain')]
final class SocialiteProviderTest extends TestCase
{
    private string $directory;
    private string $secret;
    private array $history = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/naturally-oauth-adapter-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->secret = bin2hex(random_bytes(24));
        $this->write('app_key', 'base64:'.base64_encode(random_bytes(32)));
        $this->write('db_password', bin2hex(random_bytes(24)));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    #[DataProvider('providers')]
    public function test_builds_stateful_authorization_and_exchanges_the_proof(string $providerName, string $host, string $profileHost): void
    {
        $provider = SocialProvider::from($providerName);
        $access = bin2hex(random_bytes(24));
        $refresh = bin2hex(random_bytes(24));
        $claims = match ($provider) {
            SocialProvider::Google => ['sub' => '000Subject', 'email' => 'user@gmail.com', 'email_verified' => true],
            SocialProvider::Facebook => ['id' => '000Subject', 'email' => 'user@example.test', 'email_verified' => true],
            SocialProvider::X => ['data' => ['id' => '000Subject']],
        };
        $broker = $this->broker($provider, [
            self::response(['access_token' => $access, 'refresh_token' => $refresh, 'token_type' => 'Bearer']),
            self::response($claims),
        ]);

        $authorization = $broker->begin($provider);
        $url = $authorization->url();
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $callback = 'https://naturally.test:8443/api/v1/auth/social/'.$provider->value.'/callback';
        self::assertSame($host, parse_url($url, PHP_URL_HOST));
        self::assertSame('code', $query['response_type']);
        self::assertSame($callback, $query['redirect_uri']);
        self::assertTrue(hash_equals($authorization->state(), $query['state']));
        self::assertArrayNotHasKey('client_secret', $query);
        self::assertStringNotContainsString('offline', $query['scope']);
        self::assertStringNotContainsString('openid', $query['scope']);
        self::assertSame([], $this->history);
        self::assertStringNotContainsString($authorization->state(), json_encode($authorization, JSON_THROW_ON_ERROR));

        $verifier = $authorization->verifier();
        if ($provider === SocialProvider::Facebook) {
            self::assertNull($verifier);
            self::assertArrayNotHasKey('code_challenge', $query);
        } else {
            self::assertNotNull($verifier);
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            self::assertTrue(hash_equals($challenge, $query['code_challenge']));
            self::assertSame('S256', $query['code_challenge_method']);
        }

        $code = bin2hex(random_bytes(24));
        $proof = new OAuthCallbackProof($code, $authorization->state(), $verifier);
        $identity = $broker->identify($provider, $proof);
        self::assertInstanceOf(SocialIdentity::class, $identity);
        self::assertSame('000Subject', $identity->subject());
        self::assertSame($provider === SocialProvider::Google, $identity->emailVerified);
        self::assertSame($provider === SocialProvider::X, $identity->email() === null);
        self::assertStringNotContainsString($refresh, json_encode($identity, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($code, json_encode($proof, JSON_THROW_ON_ERROR));

        self::assertCount(2, $this->history);
        $exchange = $this->history[0]['request'];
        self::assertSame('POST', $exchange->getMethod());
        parse_str((string) $exchange->getBody(), $fields);
        self::assertTrue(hash_equals($code, $fields['code']));
        self::assertSame('authorization_code', $fields['grant_type']);
        self::assertSame($callback, $fields['redirect_uri']);
        self::assertSame($verifier, $fields['code_verifier'] ?? null);
        if ($provider === SocialProvider::X) {
            self::assertStringStartsWith('Basic ', $exchange->getHeaderLine('Authorization'));
            self::assertArrayNotHasKey('client_secret', $fields);
        } else {
            self::assertTrue(hash_equals($this->secret, $fields['client_secret']));
        }
        $profile = $this->history[1]['request'];
        self::assertSame($profileHost, $profile->getUri()->getHost());
        self::assertTrue(hash_equals('Bearer '.$access, $profile->getHeaderLine('Authorization')));
        self::assertStringNotContainsString($access, (string) $profile->getUri());
    }

    public static function providers(): iterable
    {
        yield 'Google' => ['google', 'accounts.google.com', 'www.googleapis.com'];
        yield 'Facebook' => ['facebook', 'www.facebook.com', 'graph.facebook.com'];
        yield 'X' => ['x', 'x.com', 'api.x.com'];
    }

    #[DataProvider('googleMailboxClaims')]
    public function test_google_requires_authority_over_the_mailbox(array $claims, bool $authoritative): void
    {
        $broker = $this->broker(SocialProvider::Google, [
            self::response(['access_token' => 'synthetic-access-token']),
            self::response(['sub' => 'provider-id'] + $claims),
        ]);
        $authorization = $broker->begin(SocialProvider::Google);
        $proof = new OAuthCallbackProof('synthetic-code', $authorization->state(), $authorization->verifier());

        $identity = $broker->identify(SocialProvider::Google, $proof);

        self::assertSame('provider-id', $identity->subject());
        self::assertSame($authoritative, $identity->emailVerified);
        self::assertCount(2, $this->history);
    }

    public static function googleMailboxClaims(): iterable
    {
        yield 'Gmail with verified flag' => [['email' => 'user@GMAIL.COM', 'email_verified' => true], true];
        yield 'Workspace with verified flag' => [['email' => 'user@example.test', 'email_verified' => true, 'hd' => 'example.test'], true];
        yield 'previously verified external mailbox' => [['email' => 'user@example.test', 'email_verified' => true], false];
        yield 'external address that contains Gmail domain' => [['email' => 'user@gmail.com.example.test', 'email_verified' => true], false];
        yield 'empty Workspace domain' => [['email' => 'user@example.test', 'email_verified' => true, 'hd' => ''], false];
        yield 'malformed Workspace domain' => [['email' => 'user@example.test', 'email_verified' => true, 'hd' => 'https://example.test'], false];
        yield 'typed Workspace domain required' => [['email' => 'user@example.test', 'email_verified' => true, 'hd' => ['example.test']], false];
        yield 'unverified Workspace mailbox' => [['email' => 'user@example.test', 'email_verified' => false, 'hd' => 'example.test'], false];
        yield 'non-boolean confirmation' => [['email' => 'user@gmail.com', 'email_verified' => 'true'], false];
        yield 'no email' => [['email_verified' => true, 'hd' => 'example.test'], false];
    }

    public function test_disabled_provider_performs_no_http_requests(): void
    {
        $broker = $this->broker(null);
        try {
            $broker->begin(SocialProvider::Google);
            self::fail('A disabled provider started.');
        } catch (OAuthUnavailable $exception) {
            self::assertNull($exception->getPrevious());
        }
        self::assertSame([], $this->history);
    }

    public function test_google_fetches_identity_from_userinfo_for_dotted_access_tokens(): void
    {
        $access = str_repeat('a', 72).'.'.str_repeat('b', 72).'.'.str_repeat('c', 72);
        $broker = $this->broker(SocialProvider::Google, [
            self::response(['access_token' => $access]),
            self::response(['sub' => 'provider-id', 'email' => 'user@example.test', 'email_verified' => 'true']),
        ], url: 'https://naturally.test');

        $authorization = $broker->begin(SocialProvider::Google);
        parse_str(parse_url($authorization->url(), PHP_URL_QUERY), $query);
        self::assertSame('https://naturally.test/api/v1/auth/social/google/callback', $query['redirect_uri']);
        $proof = new OAuthCallbackProof('synthetic-code', $authorization->state(), $authorization->verifier());
        $identity = $broker->identify(SocialProvider::Google, $proof);
        self::assertFalse($identity->emailVerified);
        self::assertCount(2, $this->history);
        $profile = $this->history[1]['request'];
        self::assertStringEndsWith('/userinfo', $profile->getUri()->getPath());
        self::assertTrue(hash_equals('Bearer '.$access, $profile->getHeaderLine('Authorization')));
    }

    public function test_missing_required_verifier_performs_no_http_requests(): void
    {
        $broker = $this->broker(SocialProvider::Google);
        $state = $broker->begin(SocialProvider::Google)->state();
        $this->expectException(OAuthDenied::class);
        try {
            $broker->identify(SocialProvider::Google, new OAuthCallbackProof('synthetic-code', $state, null));
        } finally {
            self::assertSame([], $this->history);
        }
    }

    public function test_socialite_leaves_the_browser_query_and_session_untouched(): void
    {
        $broker = $this->broker(SocialProvider::Google, [
            self::response(['access_token' => 'synthetic-access-token']),
            self::response(['sub' => 'subject']),
        ]);
        $browser = new Request(['state' => 'browser-query-state', 'code' => 'browser-query-code']);
        $session = new Store('browser', new ArraySessionHandler(1));
        $session->put(['state' => 'browser-session-state', 'code_verifier' => 'other-flow']);
        $browser->setLaravelSession($session);
        $container = new Container();
        $container->instance('request', $browser);
        $previous = Container::getInstance();

        Container::setInstance($container);
        try {
            $authorization = $broker->begin(SocialProvider::Google);
            $proof = new OAuthCallbackProof('synthetic-code', $authorization->state(), $authorization->verifier());
            $broker->identify(SocialProvider::Google, $proof);
            self::assertSame(['state' => 'browser-query-state', 'code' => 'browser-query-code'], $browser->query->all());
            self::assertSame(['state' => 'browser-session-state', 'code_verifier' => 'other-flow'], $session->all());
        } finally {
            Container::setInstance($previous);
        }
    }

    public function test_authorization_and_proof_redact_diagnostics_and_reject_serialization(): void
    {
        $authorization = $this->broker(SocialProvider::X)->begin(SocialProvider::X);
        $code = bin2hex(random_bytes(24));
        $proof = new OAuthCallbackProof($code, $authorization->state(), $authorization->verifier());
        foreach ([$authorization, $proof] as $value) {
            $dump = print_r($value, true);
            self::assertStringNotContainsString($authorization->state(), $dump);
            self::assertStringNotContainsString($code, $dump);
            try {
                serialize($value);
                self::fail('Sensitive OAuth values must not be serialized.');
            } catch (\LogicException $exception) {
                self::assertStringNotContainsString($authorization->state(), $exception->getMessage());
            }
        }
    }

    #[DataProvider('invalidProofs')]
    public function test_invalid_proof_has_a_sanitized_error(string $code, string $state, ?string $verifier): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OAuthCallbackProof($code, $state, $verifier);
    }

    public static function invalidProofs(): iterable
    {
        $state = str_repeat('s', 40);
        yield 'empty code' => ['', $state, null];
        yield 'oversized code' => [str_repeat('c', 4097), $state, null];
        yield 'invalid state' => ['synthetic-code', '/', null];
        yield 'invalid verifier' => ['synthetic-code', $state, 'short'];
        yield 'control character' => ["code\nother", $state, null];
    }

    #[DataProvider('invalidResponses')]
    public function test_upstream_errors_are_sanitized(array $responses, string $expected, int $calls): void
    {
        $broker = $this->broker(SocialProvider::Google, $responses);
        $authorization = $broker->begin(SocialProvider::Google);
        $proof = new OAuthCallbackProof('synthetic-code', $authorization->state(), $authorization->verifier());
        try {
            $broker->identify(SocialProvider::Google, $proof);
            self::fail('An invalid provider response was accepted.');
        } catch (OAuthDenied|OAuthUnavailable $exception) {
            self::assertInstanceOf($expected, $exception);
            self::assertNull($exception->getPrevious());
            self::assertSame('', $exception->getMessage());
            self::assertCount($calls, $this->history);
        }
    }

    public static function invalidResponses(): iterable
    {
        $access = ['access_token' => 'synthetic-access-token'];
        yield 'ID token' => [[self::response($access + ['id_token' => '<synthetic>'])], OAuthDenied::class, 1];
        yield 'missing access token' => [[self::response([])], OAuthDenied::class, 1];
        yield 'wrong token type' => [[self::response($access + ['token_type' => 'stub'])], OAuthDenied::class, 1];
        yield 'null token type' => [[self::response($access + ['token_type' => null])], OAuthDenied::class, 1];
        yield 'token with whitespace' => [[self::response(['access_token' => 'invalid token'])], OAuthDenied::class, 1];
        yield 'oversized access token' => [[self::response(['access_token' => str_repeat('t', 4097)])], OAuthDenied::class, 1];
        yield 'invalid token payload' => [[new Response(200, [], '{')], OAuthDenied::class, 1];
        yield 'invalid subject' => [[self::response($access), self::response(['sub' => []])], OAuthDenied::class, 2];
        yield 'malformed subject' => [[self::response($access), self::response(['sub' => ' subject '])], OAuthDenied::class, 2];
        yield 'invalid email' => [[self::response($access), self::response(['sub' => 'subject', 'email' => []])], OAuthDenied::class, 2];
        yield 'HTTP failure' => [[new Response(503, [], '<synthetic>')], OAuthUnavailable::class, 1];
    }

    private function broker(?SocialProvider $provider, array $responses = [], string $url = 'https://naturally.test:8443'): SocialiteOAuthProvider
    {
        $data = json_decode(file_get_contents(__DIR__.'/../../settings/testing.json'), true, flags: JSON_THROW_ON_ERROR);
        $data['url'] = $url;
        if ($provider !== null) {
            $data['oauth'] = [$provider->value => ['client_id' => 'synthetic-client']];
            $this->write('oauth_'.$provider->value.'_client_secret', $this->secret);
        }
        $this->write('config.json', json_encode($data, JSON_THROW_ON_ERROR));
        $settings = RuntimeConfiguration::load($this->directory.'/config.json', $this->directory);
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new SocialiteOAuthProvider($settings, new Client(['handler' => $stack, 'allow_redirects' => false]));
    }

    private static function response(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function write(string $file, string $value): void
    {
        file_put_contents($this->directory.'/'.$file, $value);
        chmod($this->directory.'/'.$file, 0600);
    }
}
