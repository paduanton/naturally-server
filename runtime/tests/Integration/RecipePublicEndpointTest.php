<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipePublicEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testAnonymousReadAndHeadUseOnlyPublicDataAndNeverStartASession(): void
    {
        $recipe = Recipe::factory()->forAuthor($this->createUserId())->create();
        $path = '/api/v1/recipes/'.$recipe->id;
        $response = $this->browser('GET', $path)->assertOk()->assertJsonPath('data.id', $recipe->id);
        self::assertSame(['id', 'name', 'username'], array_keys($response->json('data.author')));
        self::assertSame([], $response->headers->getCookies());
        $this->browser('HEAD', $path)->assertOk()->assertContent('');
        self::assertSame(0, $this->database->connection()->table('sessions')->count());
    }

    public function testDeletedAndMissingRecipesAndNoncanonicalIdentifiersReturn404(): void
    {
        $recipe = Recipe::factory()->forAuthor($this->createUserId())->create();
        $recipe->delete();
        foreach ([(string) $recipe->id, '0', '01', '-1', '9223372036854775808'] as $id) {
            $this->browser('GET', '/api/v1/recipes/'.$id)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
    }

    public function testPublicReadsStillEnforceTheConfiguredBrowserOriginAndReadShape(): void
    {
        $recipe = Recipe::factory()->forAuthor($this->createUserId())->create();
        $path = '/api/v1/recipes/'.$recipe->id;
        $this->browser('GET', $path, server: ['HTTP_ORIGIN' => 'https://hostile.test'])->assertForbidden();
        $this->browser('GET', $path.'?include=email')->assertUnprocessable();
        self::assertSame(0, $this->database->connection()->table('sessions')->count());
    }
}
