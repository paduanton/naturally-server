<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\NewPassword;

interface LocalPasswordEstablishment
{
    public function establish(SocialCredentialProof $proof, NewPassword $password): void;
}
