<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\SaaS\Exceptions\SaaSException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

final class PlatformSettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $stored = $this->stored();

        return [
            'default_currency' => (string) ($stored['default_currency'] ?? config('saas.default_currency')),
            'default_timezone' => (string) ($stored['default_timezone'] ?? config('transport.company_default_timezone')),
            'reminder_days' => array_values($stored['reminder_days'] ?? config('saas.reminder_days_before_expiry')),
            'live_gateway_enabled' => false,
            'proration_enabled' => false,
            'grace_period_enabled' => false,
            'repeat_trial_allowed' => false,
            'automatic_renewal_charges_enabled' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(array $data): array
    {
        foreach (['live_gateway_enabled', 'proration_enabled', 'grace_period_enabled', 'repeat_trial_allowed', 'automatic_renewal_charges_enabled'] as $locked) {
            if (! empty($data[$locked])) {
                throw new SaaSException('This platform policy stays off.', 'saas_setting_locked', 422, ['setting' => $locked]);
            }
        }
        foreach (['default_currency', 'default_timezone', 'reminder_days'] as $key) {
            if (array_key_exists($key, $data)) {
                PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => ['stored' => $data[$key]]]);
            }
        }
        $this->apply();

        return $this->all();
    }

    public function apply(): void
    {
        if (! Schema::hasTable('platform_settings')) {
            return;
        }
        $stored = $this->stored();
        if (isset($stored['default_currency'])) {
            Config::set('saas.default_currency', $stored['default_currency']);
            Config::set('transport.company_default_currency', $stored['default_currency']);
        }
        if (isset($stored['default_timezone'])) {
            Config::set('transport.company_default_timezone', $stored['default_timezone']);
        }
        if (isset($stored['reminder_days'])) {
            Config::set('saas.reminder_days_before_expiry', $stored['reminder_days']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        if (! Schema::hasTable('platform_settings')) {
            return [];
        }
        $rows = [];
        foreach (PlatformSetting::query()->get() as $row) {
            $value = $row->value;
            $rows[$row->key] = is_array($value) && array_key_exists('stored', $value) ? $value['stored'] : $value;
        }

        return $rows;
    }
}
