<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Symfony\Component\HttpFoundation\Response;

final class LocalPasswordConfirmedResponse implements PasswordConfirmedResponse
{
    public function toResponse($request): Response
    {
        $request->session()->forget('_identity_social_account_id');
        return new Response('', 204, ['Cache-Control' => 'no-store, private']);
    }
}
