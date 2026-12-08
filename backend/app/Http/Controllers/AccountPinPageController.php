<?php

namespace App\Http\Controllers;

use App\Domain\Tenancy\Services\AccountRecoveryService;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\PinAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The page an emailed link opens. It works in any phone browser; the app is not needed. */
class AccountPinPageController extends Controller
{
    public function __construct(
        private readonly PinAccessService $pins,
        private readonly AccountRecoveryService $recovery,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function show(Request $request): Response
    {
        return $this->page($request, 'form');
    }

    public function store(Request $request): Response
    {
        $token = (string) $request->input('token', '');
        $pin = (string) $request->input('pin', '');
        $this->locale($request);
        $user = $token === '' ? null : $this->recovery->userForLink($token);
        if ($user === null) {
            return $this->page($request, 'invalid');
        }
        $problem = match (true) {
            preg_match('/^\d{6}$/', $pin) !== 1 => 'format',
            $pin !== (string) $request->input('pin_confirmation', '') => 'mismatch',
            PinAccessService::isWeak($pin, (string) $user->mobile) => 'weak',
            $this->pins->ownedMemberships($user)->isEmpty() => 'invalid',
            default => null,
        };
        if ($problem === 'invalid') {
            return $this->page($request, 'invalid');
        }
        if ($problem !== null) {
            return $this->page($request, 'form', $problem, $token);
        }
        if ($this->recovery->userForLink($token, consume: true) === null) {
            return $this->page($request, 'invalid');
        }

        // Opening the link proves control of the email it was sent to.
        $firstVerification = $user->email_verified_at === null;
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
        $this->pins->setPersonal($user, $pin);
        $this->recovery->endLinks($user->id);
        foreach ($this->pins->ownedMemberships($user) as $membership) {
            if ($firstVerification) {
                $this->auditLogger->log('auth.email_verified', $user, $membership->company_id, $user);
            }
            $this->auditLogger->log('auth.pin_reset_completed', $user, $membership->company_id, $user);
        }
        $this->recovery->notify($user, 'pin_reset');

        return $this->page($request, 'done');
    }

    private function locale(Request $request): void
    {
        $lang = (string) $request->input('lang', 'en');
        app()->setLocale(in_array($lang, ['en', 'hi', 'gu'], true) ? $lang : 'en');
    }

    private function page(Request $request, string $state, ?string $problem = null, string $token = ''): Response
    {
        $this->locale($request);

        return response()
            ->view('account.pin', ['state' => $state, 'problem' => $problem, 'token' => $token])
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Frame-Options', 'DENY')
            ->header('X-Robots-Tag', 'noindex');
    }
}
