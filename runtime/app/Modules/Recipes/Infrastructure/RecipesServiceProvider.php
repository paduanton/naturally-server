<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

final class RecipesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Modules\Recipes\Application\RecipeTags::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlRecipeTags::class);
        $this->app->bind(\App\Modules\Recipes\Application\RecipeInstructions::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlRecipeInstructions::class);
        $this->app->bind(\App\Modules\Recipes\Application\RecipeIngredients::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlRecipeIngredients::class);
        $this->app->bind(\App\Modules\Recipes\Application\RecipeRemoval::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlRecipeRemoval::class);
        $this->app->bind(\App\Modules\Recipes\Application\RecipeMetadataMutation::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlRecipeMetadataMutation::class);
        $this->app->bind(\App\Modules\Recipes\Application\PublicRecipeReader::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlPublicRecipeReader::class);
        $this->app->bind(\App\Modules\Recipes\Application\RecipeCreation::class, \App\Modules\Recipes\Infrastructure\Persistence\MysqlRecipeCreation::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->app->afterResolving(RateLimiter::class, static function (RateLimiter $limiter): void {
            $limiter->for('recipes-read', static fn (Request $request) => Limit::perMinute(120)
                ->by(hash_hmac('sha256', 'recipe-read-ip|'.$request->ip(), config('app.key'))));
            $limiter->for('recipes-write', static fn (Request $request) => [
                Limit::perMinute(30)->by(hash_hmac('sha256', 'recipe-write-actor|'.$request->user()->getAuthIdentifier(), config('app.key'))),
                Limit::perMinute(60)->by(hash_hmac('sha256', 'recipe-write-ip|'.$request->ip(), config('app.key'))),
            ]);
        });
        $this->loadRoutesFrom(__DIR__.'/../Http/routes.php');
    }
}
