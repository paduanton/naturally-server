<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Domain;

use InvalidArgumentException;

final readonly class InstructionList
{
    /** @var list<string> */
    public array $items;

    public function __construct(array $input)
    {
        if (!array_is_list($input) || count($input) > 100) {
            throw new InvalidArgumentException('Invalid instruction collection.');
        }
        $items = [];
        foreach ($input as $item) {
            if (!is_array($item) || array_keys($item) !== ['description'] || !is_string($item['description'])) {
                throw new InvalidArgumentException('Invalid instruction.');
            }
            $items[] = RecipeText::required($item['description'], 65535);
        }
        $this->items = $items;
    }
}
