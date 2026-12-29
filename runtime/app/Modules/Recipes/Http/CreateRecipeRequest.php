<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\RecipeInput;
use App\Modules\Recipes\Application\RecipeOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        return [
            'recipe' => 'required|array:title,description,cooking_time_seconds,category,meal_type,yields,cost,complexity,youtube_video_url,notes',
            'recipe.title' => 'required|string|max:255',
            'recipe.description' => 'required|string|max:65535',
            'recipe.cooking_time_seconds' => 'required|integer|min:0|max:4294967295',
            'recipe.category' => ['required', 'string', Rule::in(RecipeOptions::categories())],
            'recipe.meal_type' => ['required', 'string', Rule::in(RecipeOptions::mealTypes())],
            'recipe.yields' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'recipe.cost' => 'required|integer|between:1,5',
            'recipe.complexity' => 'required|integer|between:1,5',
            'recipe.youtube_video_url' => 'sometimes|nullable|string|max:2048',
            'recipe.notes' => 'sometimes|nullable|string|max:65535',
        ];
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
