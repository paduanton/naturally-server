<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\VerifiedSocialRegistration;

interface SocialRegistrationStore
{
    public function register(VerifiedSocialRegistration $registration): SocialSignInData;
}
