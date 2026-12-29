<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use Illuminate\Foundation\Http\FormRequest;

final class ReplaceIngredientsRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function validationData(): array
    {
        try {
            return ['body' => json_decode($this->getContent(), true, 512, JSON_THROW_ON_ERROR)];
        } catch (\JsonException) {
            abort(400);
        }
    }

    public function rules(): array
    {
        return [
            'body' => 'required|array:ingredients',
            'body.ingredients' => 'present|array|list|max:100',
            'body.ingredients.*' => 'required|array:measure,description',
            'body.ingredients.*.measure' => 'required|string|max:100',
            'body.ingredients.*.description' => 'required|string|max:65535',
        ];
    }
}
