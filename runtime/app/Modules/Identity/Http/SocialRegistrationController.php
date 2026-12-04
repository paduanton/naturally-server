<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\CancelSocialRegistration;
use App\Modules\Identity\Application\InspectSocialRegistration;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\RegisterSocialAccount;
use App\Modules\Identity\Application\RegistrationConflict;
use App\Modules\Identity\Application\SocialAuthenticationStore;
use App\Modules\Identity\Application\SocialRegistrationInput;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class SocialRegistrationController
{
    public function __construct(
        private RegisterSocialAccount $register,
        private InspectSocialRegistration $inspect,
        private PendingSocialRegistrationSession $pending,
        private SocialAuthenticationStore $accounts,
        private CancelSocialRegistration $cancellation,
    ) {}

    public function cancel(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        abort_if($request->server->get('QUERY_STRING', '') !== '', 400);
        if (!in_array($request->getContent(), ['', '[]', '{}'], true)) {
            throw ValidationException::withMessages(['body' => ['This operation requires an empty object.']]);
        }
        try {
            $proof = $this->pending->proof($request->session());
        } catch (OAuthDenied) {
            $proof = null;
        }
        try {
            $this->cancellation->handle($this->context($request), $proof);
        } catch (OAuthUnavailable) {
            abort(503);
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private function context(Request $request): OAuthContext
    {
        return new OAuthContext($request->session()->getId(), null);
    }

    public function show(Request $request): JsonResponse
    {
        abort_if($request->query->count() > 0, 400);
        try {
            $data = $this->inspect->handle($this->pending->proof($request->session()), $this->context($request));
        } catch (OAuthUnavailable) {
            abort(503);
        } catch (OAuthDenied) {
            throw new AuthenticationException();
        }

        return new JsonResponse(['data' => [
            'provider' => $data->provider,
            'email' => $data->email,
            'email_verified' => $data->emailVerified,
        ]]);
    }

    public function store(SocialRegistrationRequest $request): JsonResponse
    {
        $data = $request->validated('registration');
        try {
            $result = $this->register->handle(new SocialRegistrationInput(
                $data['name'], $data['username'], $data['email'], $this->pending->proof($request->session()),
            ), $this->context($request));
        } catch (OAuthUnavailable) {
            abort(503);
        } catch (OAuthDenied) {
            throw new AuthenticationException();
        } catch (RegistrationConflict) {
            abort(409);
        } catch (\DomainException|\InvalidArgumentException) {
            throw ValidationException::withMessages([
                'registration' => ['Verified email ownership and valid profile details are required.'],
            ]);
        }

        $guard = auth()->guard('web');
        $user = $guard->getProvider()->retrieveById($result->actorId);
        if ($user === null || !$this->accounts->isMethodCurrent($result->actorId, $result->methodId)) {
            throw new AuthenticationException();
        }
        $this->pending->forget($request->session());
        $guard->login($user);
        $request->session()->put('_identity_social_account_id', $result->methodId);

        return new JsonResponse(['data' => ['id' => $result->actorId]], 201);
    }
}
