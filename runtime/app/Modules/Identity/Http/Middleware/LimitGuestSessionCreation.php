<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class LimitGuestSessionCreation
{
    public function __construct(private FailClosedThrottle $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Cookie encryption has already rejected untrusted session identifiers.
        if ($request->cookies->get(config('session.cookie')) !== null) {
            return $next($request);
        }

        return $this->throttle->handle($request, $next, 'identity-guest-session');
    }
}
