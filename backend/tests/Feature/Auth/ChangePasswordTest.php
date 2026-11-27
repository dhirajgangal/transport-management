<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_change_password_and_other_tokens_are_revoked(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password1!'),
        ]);

        $deviceA = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $user->email,
            'password' => 'Password1!',
            'device_uuid' => 'device-a',
        ])->assertOk();

        $deviceB = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $user->email,
            'password' => 'Password1!',
            'device_uuid' => 'device-b',
        ])->assertOk();

        $tokenA = $deviceA->json('data.token');
        $tokenB = $deviceB->json('data.token');

        $this->withToken($tokenA)
            ->postJson('/api/v1/me/password', [
                'current_password' => 'Password1!',
                'password' => 'Password2!',
                'password_confirmation' => 'Password2!',
            ])
            ->assertOk()
            ->assertJsonPath('data.password_changed', true);

        $this->assertTrue(Hash::check('Password2!', $user->fresh()->password));

        $this->withToken($tokenB)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();

        $this->withToken($tokenA)
            ->getJson('/api/v1/me')
            ->assertOk();
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password1!'),
        ]);

        $login = $this->postJson('/api/v1/auth/mobile/login', [
            'login' => $user->email,
            'password' => 'Password1!',
            'device_uuid' => 'device-c',
        ])->assertOk();

        $this->withToken($login->json('data.token'))
            ->postJson('/api/v1/me/password', [
                'current_password' => 'wrong',
                'password' => 'Password2!',
                'password_confirmation' => 'Password2!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);
    }
}
