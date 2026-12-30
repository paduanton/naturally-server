<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Domain;

use InvalidArgumentException;

final readonly class TagList
{
    /** @var list<string> */
    public array $items;

    public function __construct(array $input)
    {
        if (!array_is_list($input) || count($input) > 100) {
            throw new InvalidArgumentException('Invalid tag collection.');
        }
        $items = [];
        foreach ($input as $tag) {
            if (!is_string($tag)) { throw new InvalidArgumentException('Invalid recipe tag.'); }
            $items[] = RecipeText::required($tag, 100);
        }
        $items = array_values(array_unique($items));
        sort($items, SORT_STRING);
        $this->items = $items;
    }
}
