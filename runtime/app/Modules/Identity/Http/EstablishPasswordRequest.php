<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Foundation\Http\FormRequest;

final class EstablishPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        try {
            return ['credential' => json_decode($this->getContent(), true, 512, JSON_THROW_ON_ERROR)];
        } catch (\JsonException) {
            abort(400);
        }
    }

    public function rules(): array
    {
        return [
            'credential' => 'required|array:password,password_confirmation',
            'credential.password' => 'required|string|min:15|max:1024|confirmed',
            'credential.password_confirmation' => 'required|string|max:1024',
        ];
    }
}
