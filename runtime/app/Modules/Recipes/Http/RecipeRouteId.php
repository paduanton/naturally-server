<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

final class RecipeRouteId
{
    public static function parse(string $value): int
    {
        $id = (int) $value;
        abort_unless($id > 0 && (string) $id === $value, 404);

        return $id;
    }
}
