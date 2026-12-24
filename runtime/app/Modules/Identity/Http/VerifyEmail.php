<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\EmailVerificationDenied;
use App\Modules\Identity\Application\EmailVerificationInput;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\VerifyEmail as VerifyEmailCase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class VerifyEmail
{
    private const string INTENT = '_identity_email_verification';

    public function __construct(private VerifyEmailCase $verify) {}

    public function __invoke(Request $request, string $id, string $hash): Response
    {
        abort_unless($request->isMethod('GET'), 405, headers: ['Allow' => 'GET']);
        if (BrowserJourney::isPrefetch($request)) {
            return $this->verifiedResponse();
        }

        $browser = BrowserJourney::current($request) === BrowserJourney::EmailVerification;
        $actor = $request->user('web')?->getAuthIdentifier();
        abort_if(!$browser && $actor === null, 401);
        abort_unless($request->hasValidSignature(), 403);

        $expires = filter_var($request->query('expires'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $revision = $request->query->has('revision')
            ? filter_var($request->query('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : null;
        abort_if($expires === false || $revision === false || ($request->query('browser') === '1' && $revision === null), 403);

        $targetId = (int) $id;
        if (!$browser) {
            return $this->complete($request, (int) $actor, $targetId, $hash, $revision, $expires);
        }

        if ($actor !== null && (int) $actor !== $targetId) {
            return BrowserJourney::emailResult('account-mismatch');
        }

        $request->session()->put(self::INTENT, [
            'target' => $targetId,
            'digest' => $hash,
            'revision' => $revision,
            'expires' => $expires,
        ]);

        return BrowserJourney::emailResult($actor === null ? 'authentication-required' : 'ready');
    }

    public function confirm(Request $request): Response
    {
        try {
            $body = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(400);
        }
        abort_unless($body instanceof \stdClass && get_object_vars($body) === [], 422);
        $intent = $request->session()->get(self::INTENT);
        abort_unless(is_array($intent), 403);

        return $this->complete(
            $request,
            (int) $request->user('web')->getAuthIdentifier(),
            $intent['target'],
            $intent['digest'],
            $intent['revision'],
            $intent['expires'],
        );
    }

    private function complete(Request $request, int $actor, int $target, string $hash, ?int $revision, int $expires): Response
    {
        try {
            $this->verify->handle(new EmailVerificationInput(
                $actor,
                $target,
                $hash,
                $revision,
                $expires,
                new SessionActor($actor, $request->session()->getId()),
            ));
        } catch (EmailVerificationDenied|InactiveSession) {
            abort(403);
        }

        return $this->verifiedResponse();
    }

    private function verifiedResponse(): Response
    {
        return new Response('', 204, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
