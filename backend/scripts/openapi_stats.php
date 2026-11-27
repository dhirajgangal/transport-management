<?php

$lines = file(dirname(__DIR__, 2).'/docs/openapi.yaml');
$inPaths = false;
$path = null;
$ops = 0;
$ids = [];
$dupIds = [];
$missingId = 0;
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
        $path = $m[1];

        continue;
    }
    if ($path && preg_match('/^    (get|post|put|patch|delete):\s*$/', $trim, $m)) {
        $ops++;
        $missingId++;

        continue;
    }
    if (preg_match('/operationId:\s*([A-Za-z0-9_]+)/', $trim, $m)) {
        $missingId--;
        if (isset($ids[$m[1]])) {
            $dupIds[] = $m[1];
        }
        $ids[$m[1]] = true;
    }
}
echo "operations=$ops with_operation_id=".count($ids)." missing_operation_id=$missingId duplicate_ids=".count($dupIds).PHP_EOL;
echo implode("\n", array_slice($dupIds, 0, 20)).PHP_EOL;
echo str_contains(implode('', $lines), 'DecimalString:') ? "schemas_ok\n" : "schemas_MISSING\n";
echo preg_match('/version: ([0-9.]+)/', implode('', array_slice($lines, 0, 10)), $v) ? "version {$v[1]}\n" : "no version\n";
