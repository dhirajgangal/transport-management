<?php

namespace App\Http\Requests\Auth;

use App\Domain\Platform\Support\PlatformPasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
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
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', $this->user()?->isPlatformAdmin() ? PlatformPasswordPolicy::rule() : Password::defaults()],
        ];
    }
}
