<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RecipeVisibility
{
    public static function query(): Builder
    {
        return Recipe::query()->whereIn('user_id', DB::table('users')->whereNull('deleted_at')->select('id'));
    }
}
