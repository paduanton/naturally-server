<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use InvalidArgumentException;

final readonly class AuthorSelection
{
    /** @var list<int> */
    public array $ids;

    /** @param list<int> $ids */
    public function __construct(array $ids)
    {
        if (count($ids) > 100) {
            throw new InvalidArgumentException('Too many public authors.');
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) {
                throw new InvalidArgumentException('Invalid public author.');
            }
        }
        $this->ids = array_values(array_unique($ids));
    }
}
