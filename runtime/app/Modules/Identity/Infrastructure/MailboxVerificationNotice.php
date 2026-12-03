<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use Illuminate\Mail\Mailable;

final class MailboxVerificationNotice extends Mailable
{
    public function __construct(#[\SensitiveParameter] private readonly string $verificationUrl) {}

    public function build(): self
    {
        $url = htmlspecialchars($this->verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return $this->subject('Confirme seu e-mail no Naturally')->html(
            '<p>Continue o cadastro no mesmo navegador em que iniciou o login social. '
            .'A verificação expira junto com esse cadastro, em até dez minutos.</p>'
            .'<p><a href="'.$url.'">Confirmar e-mail</a></p>',
        );
    }

    public function __debugInfo(): array
    {
        return ['mailboxVerification' => '[REDACTED]'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Mailbox verification mail cannot be serialized.');
    }
}
