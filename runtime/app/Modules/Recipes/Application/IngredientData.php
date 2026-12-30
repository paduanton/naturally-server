<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

final readonly class IngredientData
{
    public function __construct(public int $position, public string $measure, public string $description) {}
}
