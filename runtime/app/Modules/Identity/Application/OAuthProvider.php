<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;

interface OAuthProvider
{
    public function begin(SocialProvider $provider): OAuthAuthorization;

    /** The caller must consume the callback state from OAuthStateStore before exchange. */
    public function identify(SocialProvider $provider, OAuthCallbackProof $proof): SocialIdentity;
}
