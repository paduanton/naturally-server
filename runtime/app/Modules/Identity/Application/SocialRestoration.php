<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
use App\Modules\Identity\Domain\SocialIdentity;
interface SocialRestoration { public function restore(SocialIdentity $identity): SocialSignInData; }
