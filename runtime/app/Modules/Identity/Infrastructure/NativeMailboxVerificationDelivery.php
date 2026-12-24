<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Application\MailboxVerificationDelivery;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use Illuminate\Contracts\Mail\Mailer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final readonly class NativeMailboxVerificationDelivery implements MailboxVerificationDelivery
{
    public function __construct(private Mailer $mailer, private LoggerInterface $logger) {}

    public function send(EmailAddress $email, EnrollmentToken $token): bool
    {
        $fragment = http_build_query(['token' => $token->reveal()], '', '&', PHP_QUERY_RFC3986);
        $url = rtrim(config('app.url'), '/').'/auth/social/verify-email#'.$fragment;

        try {
            $this->mailer->send((new MailboxVerificationNotice($url))->to($email->value));

            return true;
        } catch (TransportExceptionInterface) {
            $this->logger->warning('Mailbox verification mail delivery unavailable.', []);

            return false;
        }
    }
}
