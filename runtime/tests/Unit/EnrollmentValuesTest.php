<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Identity\Domain\EmailAddress;
use App\Modules\Identity\Domain\EnrollmentToken;
use App\Modules\Identity\Domain\MailboxVerification;
use App\Modules\Identity\Domain\SocialIdentity;
use App\Modules\Identity\Domain\SocialProvider;
use App\Modules\Identity\Domain\SocialRegistrationWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnrollmentToken::class)]
#[CoversClass(MailboxVerification::class)]
#[CoversClass(SocialRegistrationWindow::class)]
#[UsesClass(EmailAddress::class)]
#[UsesClass(SocialIdentity::class)]
#[UsesClass(SocialProvider::class)]
final class EnrollmentValuesTest extends TestCase
{
    public function test_challenge_uses_the_original_proof_deadline_and_a_canonical_mailbox(): void
    {
        $identity = self::identity();
        $claim = MailboxVerification::forIdentity($identity, EmailAddress::fromString(' Person@Example.test '), 1000, 1599);

        self::assertSame($identity, $claim->identity());
        self::assertSame('person@example.test', $claim->email()->value);
        self::assertSame(1600, $claim->expiresAt);
    }

    #[DataProvider('invalidWindows')]
    public function test_outside_the_original_registration_window(int $issuedAt, int $now): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MailboxVerification::forIdentity(self::identity(), EmailAddress::fromString('person@example.test'), $issuedAt, $now);
    }

    public static function invalidWindows(): iterable
    {
        yield 'future proof' => [1000, 999];
        yield 'expires at ten minutes' => [1000, 1600];
        yield 'zero timestamp' => [0, 1];
        yield 'unrepresentable expiry' => [PHP_INT_MAX, PHP_INT_MAX];
    }

    public function test_token_is_opaque_and_safe_to_inspect(): void
    {
        $raw = bin2hex(random_bytes(32));
        $token = EnrollmentToken::fromString($raw);

        self::assertTrue(hash_equals($raw, $token->reveal()));
        self::assertStringNotContainsString($raw, print_r($token, true));
        self::assertSame('{}', json_encode($token, JSON_THROW_ON_ERROR));
        $this->expectException(\LogicException::class);
        serialize($token);
    }

    #[DataProvider('invalidTokens')]
    public function test_invalid_tokens_are_rejected(string $token): void
    {
        $this->expectException(\InvalidArgumentException::class);
        EnrollmentToken::fromString($token);
    }

    public static function invalidTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [str_repeat('a', 63)];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'not hexadecimal' => [str_repeat('z', 64)];
        yield 'trailing newline' => [str_repeat('a', 64)."\n"];
    }

    public function test_challenge_diagnostics_do_not_reveal_identity_or_email(): void
    {
        $claim = MailboxVerification::forIdentity(self::identity(), EmailAddress::fromString('person@example.test'), 1000, 1001);
        $debug = print_r($claim, true);

        self::assertStringNotContainsString('opaque-subject', $debug);
        self::assertStringNotContainsString('person@example.test', $debug);
        self::assertSame(['expiresAt' => 1600], json_decode(json_encode($claim, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
        $this->expectException(\LogicException::class);
        serialize($claim);
    }

    private static function identity(): SocialIdentity
    {
        return SocialIdentity::fromProvider(SocialProvider::Facebook, 'opaque-subject', null, false);
    }
}
