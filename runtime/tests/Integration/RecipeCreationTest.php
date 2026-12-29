<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\CreateRecipe;
use App\Modules\Recipes\Application\RecipeInput;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\DatabaseTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeCreationTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    private function actor(): SessionActor
    {
        $owner = $this->createUserId();
        $session = bin2hex(random_bytes(20));
        $this->database->connection()->table('sessions')->insert([
            'id' => $session, 'user_id' => $owner, 'payload' => '', 'last_activity' => time(),
        ]);

        return new SessionActor($owner, $session);
    }

    private function input(string $title = ' Synthetic recipe '): RecipeInput
    {
        return new RecipeInput($title, 'A synthetic recipe.', 90000, 'healthy', 'lunch', '2.5', 1, 2);
    }

    public function testCreationUsesOnlyTheSessionOwnerAndReturnsPublicAuthorData(): void
    {
        $actor = $this->actor();
        $recipe = $this->app->make(CreateRecipe::class)->handle($actor, $this->input());
        self::assertSame($actor->actorId, $recipe->author->id);
        self::assertSame('Synthetic recipe', $recipe->title);
        self::assertSame('2.50', $recipe->yields);
        self::assertSame(90000, $recipe->cookingTimeSeconds);
        self::assertSame(['id', 'name', 'username'], array_keys(get_object_vars($recipe->author)));
        $row = $this->database->connection()->table('recipes')->sole();
        self::assertSame($actor->actorId, $row->user_id);
        self::assertSame($recipe->id, $row->id);
    }

    public function testForeignOrRevokedSessionCannotCreateAnyRecipe(): void
    {
        $actor = $this->actor();
        $foreign = new SessionActor($this->createUserId(), $actor->sessionId());
        $case = $this->app->make(CreateRecipe::class);
        try {
            $case->handle($foreign, $this->input());
            self::fail('Foreign session accepted.');
        } catch (InactiveSession) {
            self::assertSame(0, $this->database->connection()->table('recipes')->count());
        }
        $this->database->connection()->table('sessions')->delete();
        $this->expectException(InactiveSession::class);
        $case->handle($actor, $this->input());
    }

    public function testInvalidMetadataCannotReachPersistence(): void
    {
        $actor = $this->actor();
        try {
            $this->app->make(CreateRecipe::class)->handle($actor, $this->input(' '));
            self::fail('Invalid recipe accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, $this->database->connection()->table('recipes')->count());
        }
    }
}
