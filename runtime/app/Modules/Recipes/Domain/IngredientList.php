<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Domain;

use InvalidArgumentException;

final readonly class IngredientList
{
    /** @var list<array{measure: string, description: string}> */
    public array $items;

    public function __construct(array $input)
    {
        if (!array_is_list($input) || count($input) > 100) {
            throw new InvalidArgumentException('Invalid ingredient collection.');
        }
        $items = [];
        foreach ($input as $item) {
            if (!is_array($item) || count($item) !== 2 ||
                !is_string($item['measure'] ?? null) || !is_string($item['description'] ?? null)) {
                throw new InvalidArgumentException('Invalid ingredient.');
            }
            $items[] = [
                'measure' => RecipeText::required($item['measure'], 100),
                'description' => RecipeText::required($item['description'], 65535),
            ];
        }
        $this->items = $items;
    }
}
