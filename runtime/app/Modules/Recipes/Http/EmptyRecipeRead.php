<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class EmptyRecipeRead
{
    public static function validate(Request $request): void
    {
        if ($request->query->count() > 0 || !in_array($request->getContent(), ['', '[]', '{}'], true)) {
            throw ValidationException::withMessages(['query' => ['Invalid recipe read.']]);
        }
    }
}
