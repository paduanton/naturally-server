<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Application;

final readonly class InstructionData
{
    public function __construct(public int $position, public string $description) {}
}
