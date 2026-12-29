<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\RecipePatch;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateRecipeRequest extends FormRequest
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

    public function rules(): array { return RecipeMetadataRules::patch(); }

    public function inputData(): RecipePatch
    {
        $data = $this->validated('recipe');
        foreach (['cooking_time_seconds', 'cost', 'complexity'] as $field) {
            if (array_key_exists($field, $data)) { $data[$field] = (int) $data[$field]; }
        }
        if (array_key_exists('yields', $data)) { $data['yields'] = (string) $data['yields']; }

        return new RecipePatch($data);
    }
}
