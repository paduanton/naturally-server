<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Recipes\Domain\RecipeSelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecipeSelection::class)]
final class RecipeSelectionTest extends TestCase
{
    public function testSelectionsAreBoundedAndKeepSearchCharactersLiteral(): void
    {
        $defaults = new RecipeSelection();
        self::assertSame(1, $defaults->page);
        self::assertSame(20, $defaults->perPage);
        self::assertSame('-created_at', $defaults->sort);
        $selected = new RecipeSelection(2, 100, 'title', '  grain %_!  ', 'healthy', 'lunch', 3, 'whole-grain');
        self::assertSame('grain %_!', $selected->query);
        self::assertSame('healthy', $selected->category->value);
        self::assertSame('lunch', $selected->mealType->value);
        self::assertSame(3, $selected->authorId);
        self::assertSame('whole-grain', $selected->tag);
    }

    #[DataProvider('invalidSelections')]
    public function testUnsupportedSelectionsFailBeforeAQuery(array $changes): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new RecipeSelection(...$changes);
    }

    public static function invalidSelections(): array
    {
        return [
            'page zero' => [['page' => 0]], 'page bound' => [['page' => 10001]],
            'empty page' => [['perPage' => 0]], 'page size bound' => [['perPage' => 101]],
            'unknown ordering' => [['sort' => 'deleted_at']], 'SQL ordering' => [['sort' => 'title desc, id']],
            'search bound' => [['query' => str_repeat('a', 101)]], 'search controls' => [['query' => "text\0"]],
            'search encoding' => [['query' => "\xFF"]], 'unknown category' => [['category' => 'unknown']],
            'unknown meal' => [['mealType' => 'unknown']], 'author id' => [['authorId' => 0]],
            'empty tag' => [['tag' => ' ']], 'tag bound' => [['tag' => str_repeat('a', 101)]],
            'tag encoding' => [['tag' => "\xFF"]], 'tag controls' => [['tag' => "two\x01words"]],
        ];
    }
}
