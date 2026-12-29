<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\InstructionData;

final class InstructionResource
{
    public static function data(InstructionData $item): array
    {
        return ['position' => $item->position, 'description' => $item->description];
    }
}
