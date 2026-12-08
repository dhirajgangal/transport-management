<?php

return [
    'hello' => 'Hello :name,',
    'expires_minutes' => 'This works for :minutes minutes and only once.',
    'expires_hours' => 'This works for :hours hours and only once.',
    'not_you' => 'If you did not ask for this, do not share this email and tell your company owner. TransportPro never asks for your PIN.',
    'code' => [
        'subject' => 'Your TransportPro code',
        'body' => 'Enter this code in the TransportPro app to confirm your email.',
    ],
    'reset' => [
        'subject' => 'Reset your TransportPro PIN',
        'body' => 'Open the link below to choose a new 6-digit PIN.',
        'button' => 'Choose a new PIN',
    ],
    'setup' => [
        'subject' => 'You are now an owner on TransportPro',
        'body' => 'You have been given owner access. Open the link below to confirm your email and choose your own 6-digit PIN.',
        'button' => 'Choose your PIN',
    ],
    'pin_reset' => [
        'subject' => 'Your TransportPro PIN was reset',
        'body' => 'Your PIN was changed using the emailed link. You have been signed out everywhere. Sign in with your new PIN.',
    ],
    'pin_changed' => [
        'subject' => 'Your TransportPro PIN was changed',
        'body' => 'Your PIN was changed from your signed-in app.',
    ],
    'email_changed' => [
        'subject' => 'Your recovery email was changed',
        'body' => 'This address no longer recovers your TransportPro account.',
    ],
    'new_device' => [
        'subject' => 'A new phone was confirmed',
        'body' => 'A new phone was confirmed for your owner account.',
    ],
    'owner_added' => [
        'subject' => 'You were added as an owner',
        'body' => 'You have owner access to one more company. Sign in with your mobile number and your PIN.',
    ],
    'page' => [
        'title' => 'Choose a new PIN',
        'intro' => 'Enter a new 6-digit PIN twice. Avoid easy numbers like 123456.',
        'pin' => 'New PIN',
        'again' => 'Enter the PIN again',
        'save' => 'Save PIN',
        'show' => 'Show PIN',
        'done_title' => 'PIN saved',
        'done' => 'Open the TransportPro app and sign in with your mobile number and new PIN.',
        'invalid_title' => 'This link no longer works',
        'invalid' => 'The link has expired or was already used. In the app, tap “Forgot PIN?” to get a new one.',
        'format' => 'The PIN must be 6 digits.',
        'mismatch' => 'The two PINs are not the same.',
        'weak' => 'This PIN is too easy to guess.',
        'retry' => 'Too many tries. Wait a minute and try again.',
    ],
];
