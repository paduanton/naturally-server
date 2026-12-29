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
final class RecipeInstructionsEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testOrderedInstructionsCanBeReplacedAndReadByThePublic(): void
    {
        $password = bin2hex(random_bytes(24));
        $owner = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $owner->email, 'password' => $password])->assertNoContent();
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        $path = '/api/v1/recipes/'.$recipe->id.'/instructions';
        $payload = ['instructions' => [['description' => ' Heat water. '], ['description' => 'Add grain.']]];
        $this->browser('PUT', $path, $payload)->assertOk()->assertExactJson([
            'data' => [['position' => 1, 'description' => 'Heat water.'], ['position' => 2, 'description' => 'Add grain.']],
        ]);
        $table = $this->database->connection()->table('instructions');
        $ids = $table->orderBy('position')->pluck('id')->all();
        $this->browser('PUT', $path, $payload)->assertOk();
        self::assertSame($ids, $table->pluck('id')->all());
        $this->browser('PUT', $path, ['instructions' => [['description' => 'Changed', 'position' => 2]]])->assertUnprocessable();
        $foreign = Recipe::factory()->forAuthor($this->createUserId())->create();
        $this->browser('PUT', '/api/v1/recipes/'.$foreign->id.'/instructions', $payload)->assertNotFound();
        $cookies = $this->browserCookies;
        $this->browserCookies = [];
        $public = $this->browser('GET', $path)->assertOk()->assertJsonPath('data.0.description', 'Heat water.');
        self::assertSame([], $public->headers->getCookies());
        $this->browserCookies = $cookies;
        $this->browser('PUT', $path, ['instructions' => []])->assertOk()->assertJsonCount(0, 'data');
        $recipe->delete();
        $this->browser('GET', $path)->assertNotFound();
    }
}
