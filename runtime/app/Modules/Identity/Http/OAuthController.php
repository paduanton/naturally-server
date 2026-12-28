<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\BeginOAuth;
use App\Modules\Identity\Application\CompleteOAuth;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\OAuthCallbackRejected;
use App\Modules\Identity\Application\OAuthConfirmationRequired;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthLinkConflict;
use App\Modules\Identity\Application\OAuthResult;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Application\SocialAccountDeleted;
use App\Modules\Identity\Application\SocialAuthenticationStore;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

final readonly class OAuthController
{
    private const string GUEST_BINDING = '_identity_oauth_guest_binding';

    public function __construct(
        private BeginOAuth $begin,
        private CompleteOAuth $complete,
        private SocialAuthenticationStore $accounts,
        private PendingSocialRegistrationSession $pending,
    ) {}

    public function login(OAuthStartRequest $request, string $provider): JsonResponse
    {
        return $this->start($request, $provider, 'login');
    }

    public function restore(OAuthStartRequest $request, string $provider): JsonResponse
    {
        return $this->start($request, $provider, 'restore');
    }

    public function link(OAuthStartRequest $request, string $provider): JsonResponse
    {
        return $this->start($request, $provider, 'link');
    }

    public function confirm(OAuthStartRequest $request, string $provider): JsonResponse
    {
        return $this->start($request, $provider, 'confirm');
    }

    private function start(Request $request, string $provider, string $purpose): JsonResponse
    {
        if ($request->user('web') === null && !$request->session()->has(self::GUEST_BINDING)) {
            $request->session()->put(self::GUEST_BINDING, bin2hex(random_bytes(32)));
        }
        $authorization = $this->execute(fn () => $this->begin->handle($this->context($request), $provider, $purpose));
        return new JsonResponse(['data' => ['authorization_url' => $authorization->url()]]);
    }

    public function callback(OAuthCallbackRequest $request, string $provider): Response
    {
        $input = $request->validated('callback');
        try {
            $result = $this->execute(fn () => $this->complete->handle(
                $this->context($request),
                $provider,
                $input['state'],
                $input['code'] ?? null,
                providerError: $input['error'] ?? null,
            ));
        } catch (OAuthCallbackRejected $exception) {
            if (BrowserJourney::current($request) !== BrowserJourney::OAuth) {
                throw new AuthenticationException();
            }

            return BrowserJourney::oauthResult($exception->outcome, $exception->returnPath());
        }
        $location = $result->returnPath();
        if ($result->isLogin()) {
            $location = $this->signIn($request, $result);
        } elseif ($result->isConfirmation()) {
            $this->stampRecentAuthentication($request, $result);
        }

        return new Response('', 303, ['Location' => $location, 'Referrer-Policy' => 'no-referrer']);
    }

    private function signIn(Request $request, OAuthResult $result): string
    {
        $registration = $result->registrationData();
        if ($registration !== null) {
            $this->pending->remember($request->session(), $registration);
            return '/auth/social/complete';
        }

        $method = $this->requireCurrentMethod($result);
        $guard = auth()->guard('web');
        $user = $guard->getProvider()->retrieveById($result->actorId);
        if ($user === null) {
            throw new AuthenticationException();
        }
        // SessionGuard rotates both the session identifier and CSRF token.
        $guard->login($user);
        $request->session()->put('_identity_social_account_id', $method);

        return $result->returnPath();
    }

    private function stampRecentAuthentication(Request $request, OAuthResult $result): void
    {
        $method = $this->requireCurrentMethod($result);
        $request->session()->put([
            'auth.password_confirmed_at' => Date::now()->getTimestamp(),
            '_identity_social_account_id' => $method,
        ]);
    }

    private function requireCurrentMethod(OAuthResult $result): int
    {
        if ($result->actorId === null || $result->methodId === null
            || !$this->accounts->isMethodCurrent($result->actorId, $result->methodId)) {
            throw new AuthenticationException();
        }
        return $result->methodId;
    }

    private function context(Request $request): OAuthContext
    {
        $confirmedAt = $request->session()->get('auth.password_confirmed_at');
        $actor = $request->user('web')?->getAuthIdentifier();
        $binding = $actor === null ? $request->session()->get(self::GUEST_BINDING) : null;

        return new OAuthContext($request->session()->getId(), $actor === null ? null : (int) $actor,
            is_int($confirmedAt) ? $confirmedAt : null, is_string($binding) ? $binding : null);
    }

    private function execute(callable $action): mixed
    {
        try {
            return $action();
        } catch (OAuthLinkConflict|SocialAccountDeleted|\DomainException) {
            abort(409);
        } catch (OAuthDenied|InactiveSession) {
            throw new AuthenticationException();
        } catch (OAuthUnavailable) {
            abort(503);
        } catch (OAuthConfirmationRequired) {
            abort(423);
        }
    }
}
