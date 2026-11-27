<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterCompanyRequest extends FormRequest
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
            'company_name' => ['required', 'string', 'max:160'],
            'company_code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:companies,code'],
            'timezone' => ['sometimes', 'timezone'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'owner_mobile' => ['required', 'string', 'max:20', 'unique:users,mobile'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'locale' => ['sometimes', 'in:en,hi,gu'],
        ];
    }
}
