<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\OAuthPurpose;
use RuntimeException;

final class OAuthCallbackRejected extends RuntimeException
{
    public function __construct(
        private readonly OAuthPurpose $purpose,
        public readonly string $outcome,
    ) {
        parent::__construct();
    }

    public function returnPath(): string
    {
        return $this->outcome === 'cancelled' ? $this->purpose->returnPath() : '/auth/complete';
    }
}
