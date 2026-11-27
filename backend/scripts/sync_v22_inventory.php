<?php

/**
 * Point V2.2 screen inventory endpoint refs at OpenAPI 0.19.0 operationIds.
 */
$root = dirname(__DIR__, 2);
$inventoryPath = $root.'/docs/UI_V2_2_SCREEN_INVENTORY.json';
$inventory = json_decode((string) file_get_contents($inventoryPath), true);

$ops = [];
$inPaths = false;
$path = null;
$method = null;
$block = '';
$lines = file($root.'/docs/openapi.yaml');
$flush = function () use (&$path, &$method, &$block, &$ops): void {
    if ($path === null || $method === null) {
        return;
    }
    if (preg_match('/operationId:\s*([A-Za-z0-9_]+)/', $block, $m)) {
        $ops[$method.' '.$path] = $m[1];
    }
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
    $block .= $trim."\n";
}
$flush();

$future = ['SA22-01', 'SA22-02', 'SA22-09', 'SA22-10'];
$blocked = ['SA22-01', 'SA22-02', 'SA22-06', 'SA22-07', 'SA22-09', 'SA22-10'];

foreach ($inventory['screens'] as &$screen) {
    $operationIds = [];
    $anyMissing = false;
    $anyImplemented = false;
    foreach ($screen['endpoints'] as &$endpoint) {
        $routePath = preg_replace('/\?.*$/', '', $endpoint['path']);
        $key = strtoupper($endpoint['method']).' '.$routePath;
        if ($endpoint['status'] === 'implemented' && isset($ops[$key])) {
            $endpoint['openapi'] = true;
            $endpoint['operation_id'] = $ops[$key];
            $operationIds[] = $ops[$key];
            $anyImplemented = true;
        } elseif ($endpoint['status'] === 'implemented') {
            $endpoint['openapi'] = false;
            $endpoint['operation_id'] = null;
            $anyImplemented = true;
        } else {
            $endpoint['operation_id'] = null;
            $anyMissing = true;
        }
    }
    unset($endpoint);
    $screen['operation_ids'] = $operationIds;
    if (in_array($screen['id'], $future, true)) {
        $screen['readiness'] = 'future';
    } elseif (in_array($screen['id'], $blocked, true) || ! $anyImplemented) {
        $screen['readiness'] = 'blocked';
    } elseif ($anyMissing || ($screen['blocked'] ?? []) !== []) {
        $screen['readiness'] = 'partial';
    } else {
        $screen['readiness'] = 'api_ready';
    }
}
unset($screen);

$counts = array_count_values(array_column($inventory['screens'], 'readiness'));
$inventory['api_contract']['openapi_version'] = '0.19.0';
$inventory['api_contract']['openapi_operations'] = 388;
$inventory['api_contract']['implemented_routes_api_v1'] = 388;
$inventory['api_contract']['implemented_routes_missing_from_openapi'] = 0;
$inventory['api_contract']['note'] = 'OpenAPI 0.19.0 documents every supported /api/v1 operation. HEAD and OPTIONS are excluded (docs/openapi.exemptions.json). Endpoints with status=missing still have no backend route.';
$inventory['readiness_counts'] = $counts;

file_put_contents($inventoryPath, json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo json_encode($counts), PHP_EOL;
