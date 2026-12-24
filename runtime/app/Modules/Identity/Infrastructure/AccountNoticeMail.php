<?php
declare(strict_types=1);
namespace App\Modules\Identity\Infrastructure;
use App\Modules\Identity\Application\AccountNoticeKind;
use Illuminate\Mail\Mailable;
final class AccountNoticeMail extends Mailable
{
    public function __construct(public readonly AccountNoticeKind $kind) {}
    public function build(): self
    {
        [$subject,$text] = match($this->kind) {
            AccountNoticeKind::Welcome=>['Boas-vindas ao Naturally','Seu cadastro foi concluído. Confirme seu e-mail quando solicitado para continuar.'],
            AccountNoticeKind::PasswordChanged=>['Suas credenciais foram atualizadas no Naturally','Uma senha local foi definida ou alterada. As sessões anteriores foram encerradas. Se não reconhece a alteração, recupere o acesso e revise seus métodos de entrada.'],
            AccountNoticeKind::EmailChanged=>['Seu e-mail foi alterado no Naturally','O endereço da conta foi alterado. As sessões anteriores foram encerradas. Se não reconhece a alteração, procure o suporte.'],
            AccountNoticeKind::AccountRestored=>['Sua conta foi restaurada no Naturally','Sua conta voltou a ficar disponível. As sessões anteriores foram encerradas. Se não reconhece a restauração, revise seus métodos de entrada.'],
        };
        $url = htmlspecialchars(rtrim(config('app.url'),'/').'/auth/login',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return $this->subject($subject)->html('<p>'.$text.'</p><p><a href="'.$url.'">Acessar Naturally</a></p>');
    }
    public function __debugInfo(): array { return ['accountNotice'=>'[REDACTED]']; }
    public function __serialize(): array { throw new \LogicException('Account notice cannot be serialized.'); }
}
