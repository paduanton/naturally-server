<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\OAuth;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\FacebookProvider;

final class FacebookAuthorizationCode extends FacebookProvider
{
    use AuthorizationCodeGuard;

    protected function getUserByToken(#[\SensitiveParameter] $token): array
    {
        $response = $this->getHttpClient()->get($this->graphUrl.'/'.$this->version.'/me', [
            RequestOptions::HEADERS => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token],
            RequestOptions::QUERY => [
                'fields' => 'id,email',
                'appsecret_proof' => hash_hmac('sha256', $token, $this->clientSecret),
            ],
        ]);

        return $this->identityClaims(json_decode((string) $response->getBody(), true), 'id');
    }
}
