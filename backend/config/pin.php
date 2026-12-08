<?php

/*
 * Secrets that pepper PIN hashes, kept apart from APP_KEY so the application key can be rotated
 * without ending every PIN. PIN_KEYS is a comma list of id:secret pairs; PIN_KEY_ID names the one new
 * PINs use. A key may only be removed once no PIN uses it (`php artisan pin:keys`).
 *
 * With no PIN_KEYS the application key is used, as before (`app`), together with
 * APP_PREVIOUS_KEYS, so existing PINs keep working through an application key rotation.
 */
$keys = [];
foreach (array_filter(array_map('trim', explode(',', (string) env('PIN_KEYS', '')))) as $pair) {
    [$id, $secret] = array_pad(explode(':', $pair, 2), 2, '');
    if ($id !== '' && $secret !== '' && $id !== 'app') {
        $keys[$id] = $secret;
    }
}

return [
    'keys' => $keys,
    'current' => env('PIN_KEY_ID') && isset($keys[env('PIN_KEY_ID')]) ? env('PIN_KEY_ID') : 'app',
];
