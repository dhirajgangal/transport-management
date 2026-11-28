<?php

namespace Database\Factories;

use App\Domain\Shared\Support\Totp;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'mobile' => '9'.fake()->unique()->numerify('#########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'locale' => 'en',
            'preferred_theme' => 'system',
            'status' => 'active',
            'is_platform_admin' => false,
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function platformAdmin(): static
    {
        return $this->state(fn () => [
            'is_platform_admin' => true,
            'platform_role' => PlatformRole::SuperAdmin,
            // MFA is mandatory for platform accounts; tests pass it with TestCase::passPlatformMfa().
            'mfa_secret' => Totp::generateSecret(),
            'mfa_confirmed_at' => now(),
        ]);
    }

    public function withoutMfa(): static
    {
        return $this->state(fn () => ['mfa_secret' => null, 'mfa_confirmed_at' => null]);
    }

    public function mobileOnly(): static
    {
        return $this->state(fn () => [
            'email' => null,
        ]);
    }
}
