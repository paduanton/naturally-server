<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Foundation\Http\FormRequest;
use JsonException;

final class OAuthStartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        $body = $this->getContent();
        try {
            return ['flow' => $body === '' ? [] : json_decode($body, true, flags: JSON_THROW_ON_ERROR)];
        } catch (JsonException) {
            abort(400);
        }
    }

    public function rules(): array
    {
        return ['flow' => ['present', 'array', 'size:0']];
    }
}
