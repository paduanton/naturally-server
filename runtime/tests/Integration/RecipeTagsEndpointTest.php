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
final class RecipeTagsEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testTagsAreReusedFilteredAndReplacedOnlyByTheRecipeOwner(): void
    {
        $password = bin2hex(random_bytes(24));
        $owner = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $owner->email, 'password' => $password])->assertNoContent();
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        $second = Recipe::factory()->forAuthor($owner->id)->create();
        $foreign = Recipe::factory()->forAuthor($this->createUserId())->create();
        $path = '/api/v1/recipes/'.$recipe->id.'/tags';
        $payload = ['tags' => [' Vegan ', 'Grain', 'grain', 'Vegan']];
        $this->browser('PUT', $path, $payload)->assertOk()->assertExactJson(['data' => ['Grain', 'Vegan']]);
        $this->browser('PUT', $path, $payload)->assertOk()->assertJsonCount(2, 'data');
        $this->browser('PUT', '/api/v1/recipes/'.$second->id.'/tags', ['tags' => ['Grain']])->assertOk();
        $this->browser('PUT', '/api/v1/recipes/'.$foreign->id.'/tags', $payload)->assertNotFound();
        $this->browser('PUT', $path, ['tags' => [['label' => 'Injected']]])->assertUnprocessable();
        $db = $this->database->connection();
        self::assertSame(2, $db->table('tags')->count());
        self::assertSame(3, $db->table('recipe_tags')->count());
        $this->browser('GET', '/api/v1/recipes?tag=Vegan')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $recipe->id);
        $this->browser('PUT', $path, ['tags' => []])->assertOk()->assertExactJson(['data' => []]);
        self::assertSame(1, $db->table('recipe_tags')->count());
        $this->browserCookies = [];
        $public = $this->browser('GET', '/api/v1/recipes/'.$second->id.'/tags')->assertOk()->assertExactJson(['data' => ['Grain']]);
        self::assertSame([], $public->headers->getCookies());
        $second->delete();
        $this->browser('GET', '/api/v1/recipes/'.$second->id.'/tags')->assertNotFound();
    }
}
