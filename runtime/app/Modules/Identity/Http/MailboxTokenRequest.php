<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Foundation\Http\FormRequest;

final class MailboxTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        $body = $this->getContent();
        abort_if($this->server('QUERY_STRING', '') !== '' || strlen($body) > 1024, 400);

        try {
            return ['proof' => json_decode($body, true, 8, JSON_THROW_ON_ERROR)];
        } catch (\JsonException) {
            abort(400);
        }
    }

    public function rules(): array
    {
        return [
            'proof' => 'required|array:token',
            'proof.token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'],
        ];
    }
}
