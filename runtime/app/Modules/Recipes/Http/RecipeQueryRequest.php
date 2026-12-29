<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\RecipeOptions;
use App\Modules\Recipes\Application\RecipeQueryInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RecipeQueryRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function validationData(): array
    {
        $raw = (string) $this->server->get('QUERY_STRING', '');
        if (strlen($raw) > 2048 || preg_match('/%(?![0-9a-f]{2})/i', $raw) ||
            !in_array($this->getContent(), ['', '[]', '{}'], true)) {
            throw ValidationException::withMessages(['query' => ['Invalid recipe query.']]);
        }
        $values = [];
        foreach (explode('&', $raw) as $part) {
            if ($part === '') { continue; }
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $key = urldecode($key);
            if (!in_array($key, ['page', 'per_page', 'sort', 'q', 'category', 'meal_type', 'author_id', 'tag'], true) ||
                array_key_exists($key, $values)) {
                throw ValidationException::withMessages(['query' => ['Invalid recipe query.']]);
            }
            $values[$key] = urldecode($value);
        }

        return ['query' => $values];
    }

    public function rules(): array
    {
        return [
            'query' => 'array:page,per_page,sort,q,category,meal_type,author_id,tag',
            'query.page' => ['sometimes', 'required', 'regex:/\A[1-9][0-9]*\z/D', 'integer', 'between:1,10000'],
            'query.per_page' => ['sometimes', 'required', 'regex:/\A[1-9][0-9]*\z/D', 'integer', 'between:1,100'],
            'query.sort' => 'sometimes|required|string|max:32',
            'query.q' => 'sometimes|string|max:100',
            'query.category' => ['sometimes', 'required', 'string', Rule::in(RecipeOptions::categories())],
            'query.meal_type' => ['sometimes', 'required', 'string', Rule::in(RecipeOptions::mealTypes())],
            'query.author_id' => ['sometimes', 'required', 'regex:/\A[1-9][0-9]*\z/D', 'integer', 'min:1'],
            'query.tag' => 'sometimes|required|string|max:100',
        ];
    }

    public function inputData(): RecipeQueryInput
    {
        $data = $this->validated('query');

        return new RecipeQueryInput((int) ($data['page'] ?? 1), (int) ($data['per_page'] ?? 20),
            $data['sort'] ?? '-created_at', $data['q'] ?? '', $data['category'] ?? null,
            $data['meal_type'] ?? null, isset($data['author_id']) ? (int) $data['author_id'] : null, $data['tag'] ?? null);
    }
}
