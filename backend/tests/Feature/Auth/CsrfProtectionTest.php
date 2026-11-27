<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Session\TokenMismatchException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_spa_origins_are_treated_as_sanctum_stateful_frontends(): void
    {
        $this->assertSame(
            ValidateCsrfToken::class,
            config('sanctum.middleware.validate_csrf_token'),
        );

        $request = Request::create('/api/v1/auth/platform/login', 'POST', server: [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_REFERER' => 'http://localhost:5173/login',
        ]);

        $this->assertTrue(EnsureFrontendRequestsAreStateful::fromFrontend($request));
    }

    public function test_csrf_middleware_rejects_requests_without_token(): void
    {
        $middleware = $this->csrfMiddlewareWithoutUnitTestBypass();

        $request = Request::create('/api/v1/auth/platform/login', 'POST', server: [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_REFERER' => 'http://localhost:5173/login',
        ]);
        $request->setLaravelSession($this->freshSession());

        $this->expectException(TokenMismatchException::class);

        $middleware->handle($request, static fn () => response('ok'));
    }

    public function test_csrf_middleware_accepts_matching_csrf_header(): void
    {
        $middleware = $this->csrfMiddlewareWithoutUnitTestBypass();
        $session = $this->freshSession();

        $request = Request::create('/api/v1/auth/platform/login', 'POST', server: [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_REFERER' => 'http://localhost:5173/login',
        ]);
        $request->setLaravelSession($session);
        $request->headers->set('X-CSRF-TOKEN', $session->token());

        $response = $middleware->handle($request, static fn () => response('ok'));

        $this->assertSame('ok', $response->getContent());
    }

    private function csrfMiddlewareWithoutUnitTestBypass(): ValidateCsrfToken
    {
        return new class(app(), app('encrypter')) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };
    }

    private function freshSession(): Store
    {
        /** @var Store $session */
        $session = app('session')->driver();
        $session->start();

        return $session;
    }
}
