<?php

namespace App\Http\Requests\Auth;

use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\CompanyMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('invite', CompanyMembership::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'role' => ['required', Rule::in(TenantRole::values())],
            // Not needed with a staff or driver PIN, or for an owner set up by their own email.
            'password' => [Rule::requiredIf(fn (): bool => ! $this->filled('pin') && ! $this->ownerByEmail()), 'nullable', Password::defaults()],
            // Office staff and drivers sign in with mobile number + PIN.
            'pin' => ['nullable', 'string', 'digits:6'],
            'current_pin' => ['sometimes', 'nullable', 'string', 'digits:6'],
            'pin_confirmation' => ['sometimes', 'nullable', 'string', 'same:pin'],
        ];
    }

    private function ownerByEmail(): bool
    {
        return $this->input('role') === TenantRole::Owner->value && $this->filled('email') && $this->filled('mobile');
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->filled('pin') && ! $this->filled('mobile')) {
                $validator->errors()->add('mobile', 'A mobile number is required for PIN sign-in.');
            }
            if ($this->filled('pin') && $this->input('role') === TenantRole::Owner->value) {
                $validator->errors()->add('pin', 'An owner chooses their own PIN from the email.');
            }
            if (! $this->filled('email') && ! $this->filled('mobile')) {
                $validator->errors()->add('email', 'Either email or mobile is required.');
            }
        });
    }
}
