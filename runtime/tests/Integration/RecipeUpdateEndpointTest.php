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
final class RecipeUpdateEndpointTest extends BrowserTestCase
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

    public function testOwnerCanPatchSelectedFieldsAndClearOptionalContent(): void
    {
        $owner = $this->login();
        $recipe = Recipe::factory()->forAuthor($owner->id)->create(['notes' => 'A note', 'youtube_video_url' => 'https://youtu.be/synthetic']);
        $title = $recipe->title;
        $this->browser('PATCH', '/api/v1/recipes/'.$recipe->id, ['description' => ' A new description ', 'notes' => null, 'youtube_video_url' => null])
            ->assertOk()->assertJsonPath('data.title', $title)->assertJsonPath('data.description', 'A new description')
            ->assertJsonPath('data.notes', null)->assertJsonPath('data.youtube_video_url', null);
        self::assertSame($owner->id, $recipe->fresh()->user_id);
    }

    public function testForeignOwnerCannotPatchAndInvalidChangesAreAtomic(): void
    {
        $owner = $this->login();
        $foreign = Recipe::factory()->forAuthor($this->createUserId())->create();
        $this->browser('PATCH', '/api/v1/recipes/'.$foreign->id, ['title' => 'Forbidden'])->assertNotFound();
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        $title = $recipe->title;
        foreach ([[], ['user_id' => $foreign->user_id], ['title' => 'Changed', 'cost' => 6],
            ['description' => null], ['youtube_video_url' => 'https://attacker.test/video']] as $changes) {
            $this->browser('PATCH', '/api/v1/recipes/'.$recipe->id, $changes)->assertUnprocessable();
            self::assertSame($title, $recipe->fresh()->title);
        }
        $this->browser('PATCH', '/api/v1/recipes/'.$recipe->id, ['title' => 'CSRF attempt'], csrf: false)->assertStatus(419);
    }
}
