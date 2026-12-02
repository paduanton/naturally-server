<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use Illuminate\Foundation\Http\FormRequest;

final class OAuthCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->isMethod('GET'), 405, headers: ['Allow' => 'GET']);
        return true;
    }

    public function validationData(): array
    {
        $raw = (string) $this->server('QUERY_STRING', '');
        abort_if(strlen($raw) > 16384, 400);
        $seen = [];
        foreach ($raw === '' ? [] : explode('&', $raw) as $pair) {
            // PHP collapses repeated parameters when it builds the query bag.
            $key = explode('[', urldecode(explode('=', $pair, 2)[0]), 2)[0];
            abort_if(preg_match('/\A[a-z_]+\z/D', $key) !== 1 || isset($seen[$key]), 400);
            $seen[$key] = true;
        }
        $callback = $this->query->all();
        abort_if(array_key_exists('code', $callback) && array_key_exists('error', $callback), 400);

        return ['callback' => $callback];
    }

    public function rules(): array
    {
        return [
            'callback' => ['required', 'array:state,code,error,error_description,scope,authuser,prompt,hd,error_reason,error_code'],
            'callback.state' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{32,128}\z/D'],
            'callback.code' => ['required_without:callback.error', 'string', 'max:4096'],
            'callback.error' => ['sometimes', 'required', 'string', 'max:128'],
            'callback.error_description' => ['sometimes', 'string', 'max:1024'],
            'callback.scope' => ['sometimes', 'string', 'max:4096'],
            'callback.authuser' => ['sometimes', 'string', 'max:32'],
            'callback.prompt' => ['sometimes', 'string', 'max:128'],
            'callback.hd' => ['sometimes', 'string', 'max:255'],
            'callback.error_reason' => ['sometimes', 'string', 'max:255'],
            'callback.error_code' => ['sometimes', 'string', 'max:32'],
        ];
    }
}
