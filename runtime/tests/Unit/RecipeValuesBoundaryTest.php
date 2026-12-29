<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\DeleteRecipe;
use App\Modules\Recipes\Application\RecipeMetadataMutation;
use App\Modules\Recipes\Application\RecipeNotFound;
use App\Modules\Recipes\Application\RecipePatch;
use App\Modules\Recipes\Application\RecipeRemoval;
use App\Modules\Recipes\Application\UpdateRecipe;
use App\Modules\Recipes\Domain\IngredientList;
use App\Modules\Recipes\Domain\InstructionList;
use App\Modules\Recipes\Domain\RecipeText;
use App\Modules\Recipes\Domain\TagList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IngredientList::class)]
#[CoversClass(InstructionList::class)]
#[CoversClass(TagList::class)]
#[CoversClass(RecipePatch::class)]
#[CoversClass(UpdateRecipe::class)]
#[CoversClass(DeleteRecipe::class)]
#[UsesClass(RecipeText::class)]
#[UsesClass(SessionActor::class)]
final class RecipeValuesBoundaryTest extends TestCase
{
    #[DataProvider('invalidValues')]
    public function testOtherApplicationCallersCannotBypassValueRules(string $class, array $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new $class($value);
    }

    public static function invalidValues(): iterable
    {
        yield 'ingredient object' => [IngredientList::class, ['position' => ['measure' => '1', 'description' => 'Grain']]];
        yield 'ingredient bound' => [IngredientList::class, array_fill(0, 101, ['measure' => '1', 'description' => 'Grain'])];
        yield 'ingredient scalar' => [IngredientList::class, [42]];
        yield 'ingredient extra' => [IngredientList::class, [['measure' => '1', 'description' => 'Grain', 'id' => 5]]];
        yield 'ingredient measure type' => [IngredientList::class, [['measure' => 1, 'description' => 'Grain']]];
        yield 'ingredient description type' => [IngredientList::class, [['measure' => '1', 'description' => null]]];
        yield 'instruction object' => [InstructionList::class, ['first' => ['description' => 'Cook.']]];
        yield 'instruction bound' => [InstructionList::class, array_fill(0, 101, ['description' => 'Cook.'])];
        yield 'instruction scalar' => [InstructionList::class, ['Cook.']];
        yield 'instruction extra' => [InstructionList::class, [['description' => 'Cook.', 'position' => 1]]];
        yield 'instruction type' => [InstructionList::class, [['description' => 1]]];
        yield 'instruction empty' => [InstructionList::class, [['description' => '   ']]];
        yield 'tag object' => [TagList::class, ['label' => 'Grain']];
        yield 'tag bound' => [TagList::class, array_fill(0, 101, 'Grain')];
        yield 'tag scalar' => [TagList::class, [7]];
        yield 'tag empty' => [TagList::class, [' ']];
        yield 'patch empty' => [RecipePatch::class, []];
        yield 'patch protected' => [RecipePatch::class, ['user_id' => 7]];
        yield 'patch integer type' => [RecipePatch::class, ['cost' => '1']];
        yield 'patch string type' => [RecipePatch::class, ['notes' => ['text']]];
        yield 'patch required null' => [RecipePatch::class, ['title' => null]];
    }

    public function testUpdatingAnInvalidIdentifierStopsBeforePersistence(): void
    {
        $repository = $this->createMock(RecipeMetadataMutation::class);
        $repository->expects($this->never())->method('patch');
        $this->expectException(RecipeNotFound::class);

        (new UpdateRecipe($repository))->handle(new SessionActor(1, ''), 0, new RecipePatch(['title' => 'Soup']));
    }

    public function testDeletingAnInvalidIdentifierStopsBeforePersistence(): void
    {
        $repository = $this->createMock(RecipeRemoval::class);
        $repository->expects($this->never())->method('remove');
        $this->expectException(RecipeNotFound::class);

        (new DeleteRecipe($repository))->handle(new SessionActor(1, ''), -1);
    }
}
