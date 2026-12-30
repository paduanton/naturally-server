<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Application\SocialAuthenticationStore;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnforceSocialSession
{
    public function __construct(private SocialAuthenticationStore $accounts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $method = $session->get('_identity_social_account_id');
        $this->assertCurrent($request);
        $response = $next($request);
        if ($method !== $session->get('_identity_social_account_id')) {
            $this->assertCurrent($request);
        }

        return $response;
    }

    private function assertCurrent(Request $request): void
    {
        $session = $request->session();
        if (!$session->exists('_identity_social_account_id')) {
            return;
        }
        $guard = auth()->guard('web');
        $method = $session->get('_identity_social_account_id');
        $actor = (int) $guard->id();
        if ($actor < 1 || !is_int($method) || $method < 1 || !$this->accounts->isMethodCurrent($actor, $method)) {
            $guard->logout();
            $session->invalidate();
            $session->regenerateToken();
            throw new AuthenticationException();
        }
    }
}
