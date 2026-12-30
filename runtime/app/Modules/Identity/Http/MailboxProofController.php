<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\ConfirmMailboxProof;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\OAuthUnavailable;
use App\Modules\Identity\Application\RequestMailboxProof;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final readonly class MailboxProofController
{
    public function __construct(
        private RequestMailboxProof $requests,
        private PendingSocialRegistrationSession $pending,
        private ConfirmMailboxProof $confirmations,
    ) {}

    public function request(MailboxEmailRequest $request): Response
    {
        $session = $request->session();
        $this->execute(fn () => $this->requests->handle(
            new OAuthContext($session->getId(), null),
            $this->pending->proof($session),
            $request->validated('mailbox.email'),
        ));

        return new Response('', 202);
    }

    public function confirm(MailboxTokenRequest $request): Response
    {
        $session = $request->session();
        $grant = $this->execute(fn () => $this->confirmations->handle(
            new OAuthContext($session->getId(), null),
            $this->pending->proof($session),
            $request->validated('proof.token'),
        ));
        $this->pending->rememberGrant($session, $grant->referenceForSession());

        return new Response('', 204);
    }

    private function execute(callable $action): mixed
    {
        try {
            return $action();
        } catch (OAuthDenied) {
            throw new AuthenticationException();
        } catch (OAuthUnavailable) {
            abort(503);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['mailbox' => ['Valid email and pending registration are required.']]);
        }
    }
}
