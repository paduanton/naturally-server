<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
use App\Modules\Identity\Domain\SocialIdentity;
final readonly class RestoreSocialAccount
{
    public function __construct(private SocialRestoration $store) {}
    public function handle(SocialIdentity $identity): SocialSignInData { return $this->store->restore($identity); }
}
