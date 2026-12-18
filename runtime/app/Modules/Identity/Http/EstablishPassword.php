<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\EstablishLocalPassword;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SocialCredentialProof;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final readonly class EstablishPassword
{
    public function __construct(private EstablishLocalPassword $establish, private PasswordChangedResponse $response) {}

    public function __invoke(EstablishPasswordRequest $request): Response
    {
        $method = $request->session()->get('_identity_social_account_id');
        $confirmed = $request->session()->get('auth.password_confirmed_at');
        if (!is_int($method) || !is_int($confirmed)) {
            throw new AuthenticationException();
        }
        $actor = new SessionActor((int) $request->user()->getAuthIdentifier(), $request->session()->getId());

        try {
            $this->establish->handle(new SocialCredentialProof($actor, $method, $confirmed), $request->validated('credential.password'));
        } catch (OAuthDenied|InactiveSession) {
            throw new AuthenticationException();
        } catch (\DomainException) {
            abort(409);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['password' => ['Invalid password.']]);
        }

        return $this->response->toResponse($request);
    }
}
