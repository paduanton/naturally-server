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
final class RecipeDeletionEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    private function login(): User
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertNoContent();

        return $user;
    }

    public function testOwnerDeletionIsIdempotentAndImmediatelyHidesPublicReads(): void
    {
        $owner = $this->login();
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        $path = '/api/v1/recipes/'.$recipe->id;
        $this->browser('DELETE', $path)->assertNoContent();
        self::assertTrue($recipe->fresh()->trashed());
        $this->browser('DELETE', $path)->assertNoContent();
        $this->browser('GET', $path)->assertNotFound();
        $this->browser('GET', '/api/v1/recipes')->assertOk()->assertJsonCount(0, 'data');
    }

    public function testForeignOwnershipCsrfAndNonemptyDeletePayloadsCannotDelete(): void
    {
        $owner = $this->login();
        $foreign = Recipe::factory()->forAuthor($this->createUserId())->create();
        $this->browser('DELETE', '/api/v1/recipes/'.$foreign->id)->assertNotFound();
        self::assertFalse($foreign->fresh()->trashed());
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        $this->browser('DELETE', '/api/v1/recipes/'.$recipe->id, ['user_id' => $foreign->user_id])->assertUnprocessable();
        $this->browser('DELETE', '/api/v1/recipes/'.$recipe->id, csrf: false)->assertStatus(419);
        self::assertFalse($recipe->fresh()->trashed());
    }
}
