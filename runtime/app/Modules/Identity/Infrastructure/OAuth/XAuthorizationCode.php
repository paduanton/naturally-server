<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\OAuth;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\XProvider;

final class XAuthorizationCode extends XProvider
{
    use AuthorizationCodeGuard;

    protected function getTokenFields(#[\SensitiveParameter] $code): array
    {
        $fields = parent::getTokenFields($code);
        unset($fields['client_secret']);

        return $fields;
    }

    protected function getUserByToken(#[\SensitiveParameter] $token): array
    {
        $response = $this->getHttpClient()->get('https://api.x.com/2/users/me', [
            RequestOptions::HEADERS => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token],
        ]);
        $body = json_decode((string) $response->getBody(), true);
        $claims = $this->identityClaims($body['data'] ?? null, 'id');

        return ['id' => $claims['id'], 'username' => null, 'name' => null, 'profile_image_url' => null];
    }
}
