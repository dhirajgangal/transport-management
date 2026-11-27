<?php

$lines = file(dirname(__DIR__, 2).'/docs/openapi.yaml');
$inPaths = false;
$path = null;
$method = null;
$block = '';
$missing = [];
$flush = function () use (&$path, &$method, &$block, &$missing): void {
    if ($path === null || $method === null) {
        return;
    }
    preg_match_all('/\{([^}]+)\}/', $path, $names);
    foreach ($names[1] as $name) {
        if (! preg_match('/name:\s*'.$name.'\b/', $block) && ! preg_match('/\{'.$name.'\}/', $block)) {
            $missing[] = "$method $path missing {$name}";
        }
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
echo count($missing)." path params not declared\n";
echo implode("\n", array_slice($missing, 0, 30))."\n";
