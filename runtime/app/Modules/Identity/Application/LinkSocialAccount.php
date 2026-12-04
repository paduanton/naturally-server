<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SocialIdentity;

final readonly class LinkSocialAccount
{
    public function __construct(private SocialLinkStore $accounts) {}

    public function handle(SessionActor $actor, SocialIdentity $identity): SocialAccountData
    {
        return $this->accounts->connectForSession($actor, $identity);
    }
}
