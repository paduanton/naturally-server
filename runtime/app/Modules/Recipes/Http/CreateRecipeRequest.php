<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\RecipeInput;
use Illuminate\Foundation\Http\FormRequest;

final class CreateRecipeRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function validationData(): array
    {
        try {
            return ['recipe' => json_decode($this->getContent(), true, 512, JSON_THROW_ON_ERROR)];
        } catch (\JsonException) {
            abort(400);
        }
    }

    public function rules(): array
    {
        return RecipeMetadataRules::create();
    }

    public function inputData(): RecipeInput
    {
        $data = $this->validated('recipe');

        return new RecipeInput(
            $data['title'], $data['description'], (int) $data['cooking_time_seconds'], $data['category'],
            $data['meal_type'], (string) $data['yields'], (int) $data['cost'], (int) $data['complexity'],
            $data['youtube_video_url'] ?? null, $data['notes'] ?? null,
        );
    }
}
