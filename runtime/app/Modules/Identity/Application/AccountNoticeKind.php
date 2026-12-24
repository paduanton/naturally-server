<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
enum AccountNoticeKind: string
{
    case Welcome='welcome';
    case PasswordChanged='password_changed';
    case EmailChanged='email_changed';
    case AccountRestored='account_restored';
}
