<?php

namespace Tests;

use App\Domain\Shared\Support\Totp;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Uri;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::now()->addHours(6));

        // Feature tests drive JSON APIs directly; CSRF is enforced for real SPA cookie flows.
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    /** Verifies the signed-in platform account's authenticator for this session. */
    protected function passPlatformMfa(User $user): void
    {
        $this->postJson('/api/v1/auth/platform/mfa/verify', [
            'code' => Totp::at((string) $user->fresh()?->mfa_secret, (int) floor(time() / 30)),
        ])->assertOk();
    }

    /**
     * @param  string  $method
     * @param  Uri|string  $uri
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     * @param  string|null  $content
     * @return TestResponse
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

        // Prevent authenticated guard users from leaking into the next HTTP call.
        $this->app['auth']->forgetGuards();

        return $response;
    }
}
