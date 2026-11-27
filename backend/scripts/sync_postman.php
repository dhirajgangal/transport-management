<?php

/**
 * Add a Postman request for every OpenAPI operation that the collection does not already call.
 * Synthetic bodies only. No secrets.
 */
$root = dirname(__DIR__, 2);
$collectionPath = $root.'/postman/TransportPro_API.postman_collection.json';
$collection = json_decode((string) file_get_contents($collectionPath), true);

$existing = [];
$walk = function (array $items) use (&$walk, &$existing): void {
    foreach ($items as $item) {
        if (isset($item['item'])) {
            $walk($item['item']);
        }
        if (! isset($item['request'])) {
            continue;
        }
        $method = strtoupper((string) ($item['request']['method'] ?? ''));
        $url = $item['request']['url'] ?? '';
        if (is_array($url)) {
            $url = $url['raw'] ?? '';
        }
        $path = preg_replace('#^\{\{baseUrl\}\}#', '', (string) $url);
        $path = preg_replace('/\?.*$/', '', $path);
        $existing[$method.' '.$path] = true;
    }
};
$walk($collection['item']);

$lines = file($root.'/docs/openapi.yaml');
$inPaths = false;
$path = null;
$method = null;
$block = '';
$added = [];
$flush = function () use (&$path, &$method, &$block, &$existing, &$added): void {
    if ($path === null || $method === null) {
        return;
    }
    $key = $method.' '.$path;
    if (isset($existing[$key])) {
        return;
    }
    preg_match('/operationId:\s*([A-Za-z0-9_]+)/', $block, $id);
    preg_match('/summary:\s*"([^"]*)"/', $block, $summary);
    $security = str_contains($block, 'sanctumCookie') ? 'cookie' : (str_contains($block, 'security:') ? 'bearer' : 'none');
    $request = [
        'name' => ($id[1] ?? $key).' — '.($summary[1] ?? $key),
        'request' => [
            'method' => $method,
            'header' => [
                ['key' => 'Accept', 'value' => 'application/json'],
                ['key' => 'X-Company-Id', 'value' => '{{companyId}}'],
            ],
            'url' => '{{baseUrl}}'.$path,
            'description' => 'Generated from OpenAPI 0.19.5 '.$key.'. Synthetic values only. Not executed in the Postman app.',
        ],
    ];
    if ($security === 'none') {
        $request['request']['auth'] = ['type' => 'noauth'];
        $request['request']['header'] = [['key' => 'Accept', 'value' => 'application/json']];
    }
    if (in_array($method, ['POST', 'PUT', 'PATCH'], true) && str_contains($block, 'application/json')) {
        $request['request']['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
        $example = [];
        if (preg_match('/example:\s*\n((?:[ \t]+.+\n)+)/', $block, $ex)) {
            foreach (preg_split("/\n/", trim($ex[1])) as $row) {
                if (preg_match('/^\s{14}([A-Za-z0-9_]+):\s*(.*)$/', $row, $f)) {
                    $value = trim($f[2], ' "');
                    $example[$f[1]] = is_numeric($value) && ! str_contains($value, '.') ? (int) $value : $value;
                }
            }
        }
        if ($example === []) {
            $example = ['client_uuid' => '00000000-0000-4000-8000-000000000001'];
        }
        $request['request']['body'] = [
            'mode' => 'raw',
            'raw' => json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ];
    }
    $added[] = $request;
};
foreach ($lines as $line) {
    $trim = rtrim($line, "\r\n");
    if (preg_match('/^paths:\s*$/', $trim)) {
        $inPaths = true;

        continue;
    }
    if ($inPaths && preg_match('/^components:\s*$/', $trim)) {
        break;
    }
    if (! $inPaths) {
        continue;
    }
    if (preg_match('/^  (\/[^:]+):\s*$/', $trim, $m)) {
        $flush();
        $path = $m[1];
        $method = null;
        $block = '';

        continue;
    }
    if (preg_match('/^    (get|post|put|patch|delete):\s*$/', $trim, $m)) {
        $flush();
        $method = strtoupper($m[1]);
        $block = '';

        continue;
    }
    $block .= $line;
}
$flush();

$collection['info']['description'] = 'Phase 0–9 REST collection. Aligns with OpenAPI 0.19.5. No real credentials, no live bank or payment-gateway calls. Requests under "OpenAPI 0.19.0 coverage" were generated from the specification. The four Phase 9 reads were executed by PHPUnit on transportpro_testing, not by a Postman click.';
$collection['item'][] = [
    'name' => 'OpenAPI 0.19.0 coverage',
    'description' => 'One request per documented operation that was not already in this collection. Documentation sync only.',
    'item' => $added,
];
file_put_contents($collectionPath, json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo 'added '.count($added).PHP_EOL;
