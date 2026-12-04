<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;

interface MailboxVerificationDelivery
{
    public function send(EmailAddress $email, EnrollmentToken $token): bool;
}
