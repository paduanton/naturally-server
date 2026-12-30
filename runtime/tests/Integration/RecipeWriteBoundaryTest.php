<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\BrowserTestCase;

#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Recipes')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class RecipeWriteBoundaryTest extends BrowserTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    private function login(User $user, string $password): void
    {
        $this->browserCookies = [];
        $this->browserIp = null;
        $this->bootstrapBrowser();
        $this->browser('POST', '/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertNoContent();
    }

    private function operations(int $id): array
    {
        $path = '/api/v1/recipes/'.$id;

        return [
            ['POST', '/api/v1/recipes', 'recipes.store', ['title' => 'Another recipe', 'description' => 'Some text',
                'cooking_time_seconds' => 0, 'category' => 'healthy', 'meal_type' => 'lunch', 'yields' => 2, 'cost' => 1, 'complexity' => 2]],
            ['PATCH', $path, 'recipes.update', ['title' => 'Changed', 'cooking_time_seconds' => 0, 'cost' => 2, 'complexity' => 1, 'yields' => '1.25']],
            ['DELETE', $path, 'recipes.destroy', []],
            ['PUT', $path.'/ingredients', 'recipes.ingredients.replace', ['ingredients' => [['measure' => '1', 'description' => 'Grain']]]],
            ['PUT', $path.'/instructions', 'recipes.instructions.replace', ['instructions' => [['description' => 'Cook.']]]],
            ['PUT', $path.'/tags', 'recipes.tags.replace', ['tags' => ['Grain']]],
        ];
    }

    public function testMalformedJsonCannotReachAnyWrite(): void
    {
        $password = bin2hex(random_bytes(24));
        $owner = User::factory()->create(['password' => $password]);
        $this->login($owner, $password);
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        foreach ($this->operations($recipe->id) as [$method, $path]) {
            $response = $this->browser($method, $path, rawBody: '{"unexpected":');
            self::assertSame(400, $response->getStatusCode(), $method.' '.$path);
            $response->assertJsonPath('code', 'invalid_request');
        }
        $this->browser('GET', '/api/v1/recipes/'.$recipe->id, ['unexpected' => true])->assertUnprocessable();
        $this->browser('DELETE', '/api/v1/recipes/'.PHP_INT_MAX)->assertNoContent();
        self::assertSame(1, Recipe::query()->count());
    }

    public function testRevocationAfterHttpAuthenticationPreventsEveryWriteAndSessionResurrection(): void
    {
        $password = bin2hex(random_bytes(24));
        $owner = User::factory()->create(['password' => $password]);
        $recipe = Recipe::factory()->forAuthor($owner->id)->create();
        $this->app->instance('test.recipe.revoke', new class {
            public function handle(Request $request, Closure $next): Response
            {
                DB::table('sessions')->where('id', $request->session()->getId())->delete();

                return $next($request);
            }
        });
        foreach ($this->operations($recipe->id) as [$method, $path, $name, $payload]) {
            $this->app->make('router')->getRoutes()->getByName($name)->middleware('test.recipe.revoke');
            $this->login($owner, $password);
            $this->browser($method, $path, $payload)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
            self::assertSame(0, DB::table('sessions')->where('user_id', $owner->id)->count());
        }
        self::assertSame($recipe->title, $recipe->fresh()->title);
        self::assertFalse($recipe->fresh()->trashed());
        self::assertSame(1, Recipe::query()->count());
        foreach (['ingredients', 'instructions', 'recipe_tags'] as $table) {
            self::assertSame(0, DB::table($table)->count());
        }
    }
}
