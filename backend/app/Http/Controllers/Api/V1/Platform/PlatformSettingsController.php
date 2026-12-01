<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\Services\PlatformSettingsService;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformSettingsController extends Controller
{
    public function __construct(private readonly PlatformSettingsService $settings) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success(['settings' => $this->settings->all()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'default_currency' => ['sometimes', 'string', 'in:INR'],
            'default_timezone' => ['sometimes', 'timezone'],
            'reminder_days' => ['sometimes', 'array', 'min:1', 'max:5'],
            'reminder_days.*' => ['integer', 'min:1', 'max:90'],
            'live_gateway_enabled' => ['sometimes', 'boolean'],
            'proration_enabled' => ['sometimes', 'boolean'],
            'grace_period_enabled' => ['sometimes', 'boolean'],
            'repeat_trial_allowed' => ['sometimes', 'boolean'],
            'automatic_renewal_charges_enabled' => ['sometimes', 'boolean'],
        ]);
        try {
            $settings = $this->settings->update($data);
        } catch (SaaSException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
        }

        return ApiResponse::success(['settings' => $settings]);
    }
}
