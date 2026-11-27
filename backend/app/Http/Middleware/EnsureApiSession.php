<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts a session for API routes that Sanctum has not already started.
 *
 * Stateful SPA requests start the session inside Sanctum. Starting it a
 * second time clears the decrypted session cookie and makes the database
 * session handler update an id that was never stored, so the browser
 * replaces the authenticated cookie and the next request is logged out.
 */
class EnsureApiSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            return $next($request);
        }

        return (new Pipeline(app()))
            ->send($request)
            ->through([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
            ])
            ->then($next);
    }
}
