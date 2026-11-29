<?php

return [
    'company_default_timezone' => env('COMPANY_DEFAULT_TIMEZONE', 'Asia/Kolkata'),
    'company_default_currency' => env('COMPANY_DEFAULT_CURRENCY', 'INR'),
    // Local/testing seeds only — never rely on this in production.
    'demo_seed_password' => env('DEMO_SEED_PASSWORD', 'Password1!'),
    // Ignored unless APP_ENV=local. Production always requires platform MFA.
    'platform_mfa_required' => filter_var(env('PLATFORM_MFA_REQUIRED', true), FILTER_VALIDATE_BOOLEAN),
    // Phase 6 SaaS plans/billing — see config/saas.php for enforcement details.
    'subscription' => [
        'plans_enabled' => true,
        'phase' => 6,
    ],
    'document_expiry_warning_days' => (int) env('DOCUMENT_EXPIRY_WARNING_DAYS', 30),
    'uploads' => [
        'max_kb' => (int) env('UPLOAD_MAX_KB', 5120),
        'allowed_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
    ],
];
