<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
use App\Modules\Identity\Domain\EmailAddress;
interface AccountNotices
{
    public function afterCommit(AccountNoticeKind $kind,EmailAddress $recipient): void;
}
