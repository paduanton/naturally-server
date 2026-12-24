<?php
declare(strict_types=1);
namespace App\Modules\Identity\Infrastructure;
use App\Modules\Identity\Application\AccountNotices;
use App\Modules\Identity\Application\AccountNoticeKind;
use App\Modules\Identity\Domain\EmailAddress;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
final readonly class NativeAccountNotices implements AccountNotices
{
    public function __construct(private Mailer $mailer,private LoggerInterface $logger) {}
    public function afterCommit(AccountNoticeKind $kind,EmailAddress $recipient): void
    {
        if (DB::transactionLevel()===0) { $this->deliver($kind,$recipient); return; }
        DB::afterCommit(fn () => $this->deliver($kind,$recipient));
    }
    private function deliver(AccountNoticeKind $kind,EmailAddress $recipient): void
    {
        try { $this->mailer->send((new AccountNoticeMail($kind))->to($recipient->value)); }
        catch (TransportExceptionInterface) { $this->logger->warning('Account notice delivery unavailable.',[]); }
    }
}
