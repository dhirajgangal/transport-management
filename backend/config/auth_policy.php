<?php

/*
 * Mobile sign-in policy (UAT-017). The legacy switches stay on while installed apps move to the
 * 6-digit PIN; a membership stops accepting the old ways by itself at its first 6-digit sign-in.
 */
return [
    // Email + password sign-in from the mobile app for memberships that have not moved to a PIN.
    'legacy_password' => (bool) env('AUTH_LEGACY_PASSWORD', true),
    // 4-digit staff and driver PINs set before this policy.
    'legacy_pin' => (bool) env('AUTH_LEGACY_PIN', true),
    // An owner confirms each new phone with a code sent to their verified email.
    'owner_device_check' => (bool) env('AUTH_OWNER_DEVICE_CHECK', true),
    // Public address of the PIN reset page. Must be HTTPS in production.
    // How long a temporary PIN from the Super Admin or the console works (UAT-021).
    'temporary_pin_minutes' => (int) env('AUTH_TEMPORARY_PIN_MINUTES', 30),

    'link_url' => env('AUTH_LINK_URL') ?: env('APP_URL', 'http://localhost'),
];
