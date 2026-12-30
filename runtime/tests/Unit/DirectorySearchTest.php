<?php
declare(strict_types=1);
namespace Tests\Unit;
use App\Modules\Identity\Domain\DirectorySearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
#[CoversClass(DirectorySearch::class)]
final class DirectorySearchTest extends TestCase
{
    public function testSearchNormalizesWhitespaceAndCaseWithoutChangingLiteralWildcards(): void
    {
        self::assertSame('josé silva',DirectorySearch::fromString("  JOSÉ\u{00a0}  Silva ")->value);
        self::assertSame('%_!\\',DirectorySearch::fromString('%_!\\')->value);
        self::assertSame('',DirectorySearch::fromString('   ')->value);
        self::assertSame(str_repeat('é',100),DirectorySearch::fromString(str_repeat('É',100))->value);
    }
    #[DataProvider('invalidQueries')]
    public function testMalformedAndUnboundedSearchIsRejected(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DirectorySearch::fromString($value);
    }
    public static function invalidQueries(): array
    {
        return [[str_repeat('x',101)],["name\nother"],["name\0"],["\xFF"]];
    }
}
