<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Foundation\Http\FormRequest;

final class SocialRegistrationRequest extends FormRequest
{
    public function validationData(): array
    {
        $body = $this->getContent();
        abort_if(strlen($body) > 8192, 413);
        try {
            return ['registration' => json_decode($body, true, 8, JSON_THROW_ON_ERROR)];
        } catch (\JsonException) {
            abort(400);
        }
    }

    public function rules(): array
    {
        return [
            'registration' => ['required', 'array:name,username,email'],
            'registration.name' => ['required', 'string', 'max:255'],
            'registration.username' => ['required', 'string', 'min:4', 'max:20'],
            'registration.email' => ['required', 'string', 'max:255'],
        ];
    }
}
