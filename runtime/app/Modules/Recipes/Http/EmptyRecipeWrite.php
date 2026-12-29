<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class EmptyRecipeWrite
{
    public static function validate(Request $request): void
    {
        try {
            $body = $request->getContent();
            $data = json_decode($body === '' ? '{}' : $body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(400);
        }
        if ($data !== []) {
            throw ValidationException::withMessages(['body' => ['This operation requires an empty object.']]);
        }
    }
}
