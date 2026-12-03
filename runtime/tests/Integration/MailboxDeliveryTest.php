<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\EnrollmentChallenges;
use App\Modules\Identity\Application\MailboxVerificationDelivery;
use App\Modules\Identity\Application\OAuthContext;
use App\Modules\Identity\Application\OAuthDenied;
use App\Modules\Identity\Application\RequestMailboxProof;
use App\Modules\Identity\Application\SocialRegistrationProof;
use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Modules\Identity\Infrastructure\MailboxVerificationNotice;
use App\Modules\Identity\Infrastructure\NativeMailboxVerificationDelivery;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class MailboxDeliveryTest extends BrowserTestCase
{
    public function test_delivery_does_not_create_or_verify_an_existing_account(): void
    {
        Mail::fake();
        $existing = User::factory()->create(['email' => 'selected@example.test', 'email_verified_at' => null]);
        $context = new OAuthContext(bin2hex(random_bytes(20)), null);
        $proof = new SocialRegistrationProof('facebook', 'provider-subject', null, false, time());
        $challenges = $this->app->make(EnrollmentChallenges::class);

        try {
            $this->app->make(RequestMailboxProof::class)->handle($context, $proof, 'Selected@Example.test');

            Mail::assertSent(MailboxVerificationNotice::class, function (MailboxVerificationNotice $notice) use ($existing): bool {
                self::assertTrue($notice->hasTo($existing->email));
                $html = $notice->render();
                self::assertStringContainsString('/auth/social/verify-email#token=', $html);
                self::assertStringNotContainsString('?token=', $html);
                self::assertStringNotContainsString('provider-subject', $html);

                return true;
            });
            self::assertSame(1, User::count());
            self::assertNull($existing->fresh()->email_verified_at);
        } finally {
            $challenges->forget($context, $proof);
        }
    }

    public function test_transport_failure_logs_only_a_generic_warning(): void
    {
        $mailer = $this->createStub(Mailer::class);
        $mailer->method('send')->willThrowException(new TransportException('Untrusted transport text'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Mailbox verification mail delivery unavailable.', []);
        $delivery = new NativeMailboxVerificationDelivery($mailer, $logger);

        self::assertFalse($delivery->send(
            EmailAddress::fromString('person@example.test'),
            EnrollmentToken::fromString(bin2hex(random_bytes(32))),
        ));
    }

    public function test_notice_redacts_the_link_and_cannot_be_serialized(): void
    {
        $token = bin2hex(random_bytes(32));
        $notice = new MailboxVerificationNotice('https://naturally.test/auth/social/verify-email#token='.$token);

        ob_start();
        try {
            var_dump($notice);
            $debug = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertStringContainsString('[REDACTED]', $debug);
        self::assertStringNotContainsString($token, $debug);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Mailbox verification mail cannot be serialized.');
        serialize($notice);
    }

    public function test_failed_delivery_revokes_its_challenge(): void
    {
        $attempt = new class implements MailboxVerificationDelivery
        {
            public EnrollmentToken $token;

            public function send(EmailAddress $email, EnrollmentToken $token): bool
            {
                $this->token = $token;

                return false;
            }
        };
        $this->app->instance(MailboxVerificationDelivery::class, $attempt);
        $context = new OAuthContext(bin2hex(random_bytes(20)), null);
        $proof = new SocialRegistrationProof('x', 'provider-subject', null, false, time());
        $challenges = $this->app->make(EnrollmentChallenges::class);

        try {
            $this->app->make(RequestMailboxProof::class)->handle($context, $proof, 'person@example.test');

            $this->expectException(OAuthDenied::class);
            $challenges->consume($context, $proof, $attempt->token);
        } finally {
            $challenges->forget($context, $proof);
        }
    }
}
