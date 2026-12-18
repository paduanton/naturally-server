<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\OAuthAuthorization;
use App\Modules\Identity\Application\OAuthCallbackProof;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthProvider;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Infrastructure\OAuth\FacebookAuthorizationCode;
use App\Modules\Identity\Infrastructure\OAuth\GoogleAuthorizationCode;
use App\Modules\Identity\Infrastructure\OAuth\XAuthorizationCode;
use App\Shared\Infrastructure\RuntimeConfiguration;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;

final readonly class SocialiteOAuthProvider implements OAuthProvider
{
    public function __construct(private RuntimeConfiguration $settings, private ClientInterface $http) {}

    public function begin(SocialProvider $provider): OAuthAuthorization
    {
        $request = $this->request();
        $url = $this->driver($provider, $request)->redirect()->getTargetUrl();

        return new OAuthAuthorization($url, $request->session()->pull('state'), $request->session()->pull('code_verifier'));
    }

    public function identify(SocialProvider $provider, OAuthCallbackProof $proof): SocialIdentity
    {
        $requiresPkce = $provider !== SocialProvider::Facebook;
        if (($proof->verifier() !== null) !== $requiresPkce) {
            throw new OAuthDenied();
        }

        $request = $this->request($proof);
        try {
            $user = $this->driver($provider, $request)->user();
            $subject = $user->getId();
            $email = $user->getEmail();
            if (!is_string($subject) || ($email !== null && !is_string($email))) {
                throw new OAuthDenied();
            }

            $authoritativeEmail = $provider === SocialProvider::Google
                && $this->googleHasMailboxAuthority($email, $user->user);

            return SocialIdentity::fromProvider($provider, $subject, $email, $authoritativeEmail);
        } catch (GuzzleException) {
            throw new OAuthUnavailable();
        } catch (InvalidStateException|\InvalidArgumentException) {
            throw new OAuthDenied();
        }
    }

    /** @param array<string, mixed> $claims */
    private function googleHasMailboxAuthority(#[\SensitiveParameter] ?string $email, #[\SensitiveParameter] array $claims): bool
    {
        if ($email === null || ($claims['email_verified'] ?? false) !== true) {
            return false;
        }
        if (str_ends_with(strtolower($email), '@gmail.com')) {
            return true;
        }

        // Google can verify an external mailbox at signup without hosting it.
        $hostedDomain = $claims['hd'] ?? null;

        return is_string($hostedDomain)
            && filter_var($hostedDomain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private function request(?OAuthCallbackProof $proof = null): Request
    {
        // Laravel Socialite reads and consumes its own session keys. The BFF keeps
        // the authoritative one-time state in Redis and passes the consumed proof here.
        $request = new Request($proof === null ? [] : ['code' => $proof->code(), 'state' => $proof->state()]);
        $session = new Store('oauth-exchange', new ArraySessionHandler(1));
        if ($proof !== null) {
            $session->put(['state' => $proof->state(), 'code_verifier' => $proof->verifier()]);
        }
        $request->setLaravelSession($session);

        return $request;
    }

    private function driver(SocialProvider $provider, Request $request): AbstractProvider
    {
        $client = $this->settings->oauthClient($provider->value);
        if ($client === null) {
            throw new OAuthUnavailable();
        }

        $origin = parse_url($this->settings->url);
        $port = isset($origin['port']) ? ':'.$origin['port'] : '';
        $callback = 'https://'.$origin['host'].$port.'/api/v1/auth/social/'.$provider->value.'/callback';
        $class = match ($provider) {
            SocialProvider::Google => GoogleAuthorizationCode::class,
            SocialProvider::Facebook => FacebookAuthorizationCode::class,
            SocialProvider::X => XAuthorizationCode::class,
        };
        $driver = new $class($request, $client['client_id'], $client['client_secret'], $callback);
        $driver->setHttpClient($this->http);

        return match ($provider) {
            SocialProvider::Google => $driver->setScopes([
                'https://www.googleapis.com/auth/userinfo.profile',
                'https://www.googleapis.com/auth/userinfo.email',
            ])->enablePKCE(),
            SocialProvider::Facebook => $driver,
            SocialProvider::X => $driver->setScopes(['users.read', 'tweet.read'])->enablePKCE(),
        };
    }
}
