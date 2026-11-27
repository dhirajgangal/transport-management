<?php

return [
    /*
    | Phase 6 SaaS billing. Live payment gateway remains disabled until approved.
    | Existing companies without subscription_enforcement stay in compatibility mode.
    */
    'billing_implemented' => true,
    'live_gateway_enabled' => (bool) env('SAAS_LIVE_GATEWAY', false),
    'default_currency' => env('SAAS_DEFAULT_CURRENCY', 'INR'),
    'compatibility_open_without_enforcement' => true,
    // Commercial policies intentionally blocked until approved:
    'grace_period_enabled' => false,
    'proration_enabled' => false,
    'repeat_trial_allowed' => false,
    'automatic_renewal_charges_enabled' => false,
    'test_provider' => [
        'name' => 'test',
        'webhook_secret' => env('SAAS_TEST_WEBHOOK_SECRET', 'test-saas-webhook-secret'),
    ],
    'reminder_days_before_expiry' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('SAAS_REMINDER_DAYS', '7,3,1')),
    ))),
];
