<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_uuid' => ['sometimes', 'string', 'max:64'],
            'device_name' => ['sometimes', 'string', 'max:120'],
            'platform' => ['sometimes', 'string', 'max:32'],
        ];
    }
}
