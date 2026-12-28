<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

enum BrowserJourney
{
    case EmailVerification;
    case OAuth;

    private const string ATTRIBUTE = '_identity_browser_journey';

    public static function record(Request $request, bool $documentNavigation): void
    {
        if (!$request->isMethod('GET') || self::isPrefetch($request)) {
            return;
        }

        $journey = match (true) {
            $request->routeIs('identity.email.verify') => self::EmailVerification,
            $request->routeIs('identity.social.callback') => self::OAuth,
            default => null,
        };
        if ($journey === null) {
            return;
        }

        $acceptsDocument = $request->header('Sec-Fetch-Mode') === null
            && in_array('text/html', $request->getAcceptableContentTypes(), true)
            && $request->prefers(['text/html', 'application/json']) === 'text/html';
        $sentByMail = $journey === self::EmailVerification && $request->query('browser') === '1';
        if ($documentNavigation || $sentByMail || $acceptsDocument) {
            $request->attributes->set(self::ATTRIBUTE, $journey);
        }
    }

    public static function current(Request $request): ?self
    {
        $journey = $request->attributes->get(self::ATTRIBUTE);

        return $journey instanceof self ? $journey : null;
    }

    public static function isPrefetch(Request $request): bool
    {
        return in_array('prefetch', explode(';', strtolower((string) $request->header('Sec-Purpose'))), true)
            || strtolower((string) $request->header('Purpose')) === 'prefetch';
    }

    public static function emailResult(string $result): Response
    {
        $location = match ($result) {
            'ready' => '/auth/email-verification?result=ready',
            'account-mismatch' => '/auth/email-verification?result=account-mismatch',
            'authentication-required' => '/auth/login?intent=email-verification',
            'rate-limited' => '/auth/email-verification?result=rate-limited',
            'unavailable' => '/auth/email-verification?result=unavailable',
            default => '/auth/email-verification?result=invalid',
        };

        return self::redirect($location);
    }

    public static function oauthResult(string $result, string $returnPath = '/auth/complete'): Response
    {
        $location = $returnPath === '/settings/security' ? '/settings/security' : '/auth/complete';
        $publicCode = match ($result) {
            'cancelled', 'conflict', 'reauthentication-required', 'rate-limited', 'unavailable' => $result,
            default => 'invalid',
        };

        return self::redirect($location.'?result='.$publicCode);
    }

    public static function forProblem(Request $request, Response $problem): Response
    {
        $journey = self::current($request);
        if ($journey === null) {
            return $problem;
        }

        $result = match ($problem->getStatusCode()) {
            409 => 'conflict',
            423 => 'reauthentication-required',
            429 => 'rate-limited',
            500, 503 => 'unavailable',
            default => 'invalid',
        };
        $response = $journey === self::EmailVerification ? self::emailResult($result) : self::oauthResult($result);

        foreach (['Retry-After', 'X-Request-ID'] as $header) {
            if ($problem->headers->has($header)) {
                $response->headers->set($header, $problem->headers->get($header));
            }
        }

        return $response;
    }

    private static function redirect(string $location): Response
    {
        return new Response('', 303, [
            'Location' => $location,
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
