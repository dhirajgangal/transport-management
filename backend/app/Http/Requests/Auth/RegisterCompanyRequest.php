<?php

namespace App\Http\Requests\Auth;

use App\Domain\Tenancy\Services\PinAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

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
            // The app registers with a 6-digit PIN; older apps may send a password until that is retired.
            'pin' => [...(config('auth_policy.legacy_password') ? ['sometimes'] : []), 'required', 'string', 'digits:6', 'confirmed'],
            'password' => ['required_without:pin', 'confirmed', Password::defaults()],
            'locale' => ['sometimes', 'in:en,hi,gu'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('pin') || $validator->errors()->has('pin')) {
                return;
            }
            $mobile = (string) $this->input('owner_mobile');
            if (strlen(PinAccessService::normalizeMobile($mobile)) !== 10) {
                $validator->errors()->add('owner_mobile', 'A 10-digit mobile number is needed for PIN sign-in.');
            } elseif (PinAccessService::isWeak((string) $this->input('pin'), $mobile)) {
                $validator->errors()->add('pin', 'This PIN is too easy to guess.');
            }
        });
    }
}
