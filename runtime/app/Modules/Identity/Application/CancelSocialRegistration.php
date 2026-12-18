<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;

final readonly class CancelSocialRegistration
{
    public function __construct(private EnrollmentChallenges $challenges) {}
    public function handle(OAuthContext $context, ?SocialRegistrationProof $proof): void
    {
        if ($context->actorId !== null) { throw new OAuthDenied(); }
        if ($proof !== null) { $this->challenges->forget($context, $proof); }
    }
}
