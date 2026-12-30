<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\OAuth;

use App\Modules\Identity\Application\OAuthDenied;

trait AuthorizationCodeGuard
{
    public function getAccessTokenResponse(#[\SensitiveParameter] $code): array
    {
        try {
            $response = parent::getAccessTokenResponse($code);
        } catch (\TypeError) {
            throw new OAuthDenied();
        }

        if (!is_array($response) || array_key_exists('id_token', $response)) {
            throw new OAuthDenied();
        }

        $token = $response['access_token'] ?? null;
        $tokenType = array_key_exists('token_type', $response) ? $response['token_type'] : 'Bearer';
        if (!is_string($token) || strlen($token) > 4096
            || preg_match('#\A[A-Za-z0-9._~+/-]+=*\z#', $token) !== 1
            || !is_string($tokenType) || strcasecmp($tokenType, 'Bearer') !== 0) {
            throw new OAuthDenied();
        }

        return ['access_token' => $token];
    }

    /** @return array<string, mixed> */
    private function identityClaims(#[\SensitiveParameter] mixed $data, string $subjectKey): array
    {
        if (!is_array($data) || !is_string($data[$subjectKey] ?? null)) {
            throw new OAuthDenied();
        }

        return $data;
    }
}
