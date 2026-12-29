<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeIngredientsEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    private function ownedRecipe(): Recipe
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertNoContent();

        return Recipe::factory()->forAuthor($user->id)->create();
    }

    public function testOrderedReplacementIsIdempotentAndPublicReadingDoesNotCreateACookie(): void
    {
        $recipe = $this->ownedRecipe();
        $path = '/api/v1/recipes/'.$recipe->id.'/ingredients';
        $payload = ['ingredients' => [
            ['measure' => '1 cup', 'description' => 'Grain'], ['measure' => '2 cups', 'description' => 'Water'],
        ]];
        $this->browser('PUT', $path, $payload)->assertOk()->assertJsonPath('data.0.position', 1)->assertJsonPath('data.1.description', 'Water');
        $ids = $this->database->connection()->table('ingredients')->orderBy('position')->pluck('id')->all();
        $this->browser('PUT', $path, $payload)->assertOk();
        self::assertSame($ids, $this->database->connection()->table('ingredients')->orderBy('position')->pluck('id')->all());
        $cookies = $this->browserCookies;
        $this->browserCookies = [];
        $response = $this->browser('GET', $path)->assertOk()->assertJsonCount(2, 'data');
        self::assertSame([], $response->headers->getCookies());
        $this->browserCookies = $cookies;
        $this->browser('PUT', $path, ['ingredients' => []])->assertOk()->assertJsonCount(0, 'data');
        self::assertSame(0, $this->database->connection()->table('ingredients')->count());
    }

    public function testForeignOrInvalidCollectionsCannotChangeTheStoredIngredients(): void
    {
        $recipe = $this->ownedRecipe();
        $foreign = Recipe::factory()->forAuthor($this->createUserId())->create();
        $payload = ['ingredients' => [['measure' => '1', 'description' => 'Grain']]];
        $this->browser('PUT', '/api/v1/recipes/'.$foreign->id.'/ingredients', $payload)->assertNotFound();
        $path = '/api/v1/recipes/'.$recipe->id.'/ingredients';
        $this->browser('PUT', $path, $payload)->assertOk();
        foreach ([['measure' => '', 'description' => 'Changed'], ['measure' => '1', 'description' => 'Changed', 'recipe_id' => $foreign->id]] as $invalid) {
            $this->browser('PUT', $path, ['ingredients' => [$invalid]])->assertUnprocessable();
        }
        self::assertSame('Grain', $this->database->connection()->table('ingredients')->value('description'));
        $this->browser('PUT', $path, $payload, csrf: false)->assertStatus(419);
        $recipe->delete();
        $this->browser('GET', $path)->assertNotFound();
    }
}
