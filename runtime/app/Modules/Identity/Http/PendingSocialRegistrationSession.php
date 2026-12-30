<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\SocialRegistrationProof;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;

final class PendingSocialRegistrationSession
{
    private const string KEY = '_identity_social_registration';
    private const int VERSION = 1;

    /** @param array{provider: string, subject: string, email: ?string, verified: bool} $identity */
    public function remember(Session $session, #[\SensitiveParameter] array $identity): void
    {
        $session->put(self::KEY, $identity + [
            'version' => self::VERSION,
            'issued_at' => Date::now()->getTimestamp(),
        ]);
    }

    public function proof(Session $session): SocialRegistrationProof
    {
        $data = $session->get(self::KEY);
        // Older sessions predate the corrected provider email authority check.
        if (!is_array($data) || ($data['version'] ?? null) !== self::VERSION
            || !is_string($data['provider'] ?? null) || !is_string($data['subject'] ?? null)
            || !array_key_exists('email', $data) || ($data['email'] !== null && !is_string($data['email']))
            || !is_bool($data['verified'] ?? null) || !is_int($data['issued_at'] ?? null)) {
            throw new OAuthDenied();
        }

        return SocialRegistrationProof::fromSession($data['provider'], $data['subject'], $data['email'],
            $data['verified'], $data['issued_at'], $this->grant($data));
    }

    public function rememberGrant(Session $session, #[\SensitiveParameter] string $reference): void
    {
        $this->proof($session);
        $session->put(self::KEY.'.mailbox_grant', $reference);
    }

    public function forget(Session $session): void
    {
        $session->forget(self::KEY);
    }

    private function grant(array $data): ?string
    {
        if (!array_key_exists('mailbox_grant', $data)) {
            return null;
        }
        if (!is_string($data['mailbox_grant'])) {
            throw new OAuthDenied();
        }
        return $data['mailbox_grant'];
    }
}
