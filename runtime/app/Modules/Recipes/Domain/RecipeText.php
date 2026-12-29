<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Domain;

use InvalidArgumentException;

final class RecipeText
{
    public static function required(string $value, int $maximumCharacters): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('//u', $value) !== 1 || str_contains($value, "\0") ||
            strlen($value) > 65535 || mb_strlen($value, 'UTF-8') > $maximumCharacters) {
            throw new InvalidArgumentException('Invalid recipe text.');
        }

        return $value;
    }
}
