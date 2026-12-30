<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\IngredientData;

final class IngredientResource
{
    public static function data(IngredientData $item): array
    {
        return ['position' => $item->position, 'measure' => $item->measure, 'description' => $item->description];
    }
}
