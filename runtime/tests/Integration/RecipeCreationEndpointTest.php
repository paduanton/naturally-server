<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Infrastructure\Persistence\User;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeCreationEndpointTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    private function payload(): array
    {
        return ['title' => 'A synthetic recipe', 'description' => 'A synthetic description.',
            'cooking_time_seconds' => 90000, 'category' => 'healthy', 'meal_type' => 'lunch',
            'yields' => '2.50', 'cost' => 2, 'complexity' => 3];
    }

    private function login(): User
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create(['password' => $password]);
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertNoContent();

        return $user;
    }

    public function testCreationReturnsTheNewResourceAndNeverAcceptsAnOwnerFromTheClient(): void
    {
        $owner = $this->login();
        $response = $this->browser('POST', '/api/v1/recipes', $this->payload())->assertCreated();
        $id = $response->json('data.id');
        $response->assertHeader('Location', '/api/v1/recipes/'.$id)->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.author.id', $owner->id)->assertJsonPath('data.yields', '2.50')
            ->assertJsonPath('data.cooking_time_seconds', 90000);
        self::assertArrayNotHasKey('email', $response->json('data.author'));
        foreach (['user_id', 'users_id', 'author', 'deleted_at'] as $field) {
            $this->browser('POST', '/api/v1/recipes', $this->payload() + [$field => 123])->assertUnprocessable();
        }
        self::assertSame(1, $this->database->connection()->table('recipes')->count());
    }

    public function testAuthenticationCsrfAndOriginAreRequiredBeforeAnyWrite(): void
    {
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/recipes', $this->payload())->assertUnauthorized();
        $this->login();
        $this->browser('POST', '/api/v1/recipes', $this->payload(), csrf: false)->assertStatus(419);
        $this->browser('POST', '/api/v1/recipes', $this->payload(), ['HTTP_ORIGIN' => 'https://hostile.test'])->assertForbidden();
        self::assertSame(0, $this->database->connection()->table('recipes')->count());
    }

    public function testInvalidDomainBoundsAndUrlsReturnSanitizedValidationErrors(): void
    {
        $this->login();
        foreach ([['title' => ''], ['yields' => '0'], ['yields' => '1.001'], ['cost' => 6],
            ['category' => 'unknown'], ['cooking_time_seconds' => -1],
            ['youtube_video_url' => 'https://youtube.com.attacker.test/video']] as $changes) {
            $this->browser('POST', '/api/v1/recipes', array_replace($this->payload(), $changes))
                ->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
        }
        self::assertSame(0, $this->database->connection()->table('recipes')->count());
    }
}
