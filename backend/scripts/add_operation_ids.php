<?php

$path = dirname(__DIR__, 2).'/docs/openapi.yaml';
$lines = file($path);
$ids = [];
foreach ($lines as $line) {
    if (preg_match('/operationId:\s*([A-Za-z0-9_]+)/', $line, $m)) {
        $ids[$m[1]] = true;
    }
}

$out = [];
$inPaths = false;
$currentPath = null;
$count = count($lines);
for ($i = 0; $i < $count; $i++) {
    $trim = rtrim($lines[$i], "\r\n");
    $out[] = $lines[$i];
    if (preg_match('/^paths:\s*$/', $trim)) {
        $inPaths = true;

        continue;
    }
    if ($inPaths && preg_match('/^components:\s*$/', $trim)) {
        $inPaths = false;

        continue;
    }
    if (! $inPaths) {
        continue;
    }
    if (preg_match('/^  (\/[^:]+):\s*$/', $trim, $m)) {
        $currentPath = $m[1];

        continue;
    }
    if ($currentPath && preg_match('/^    (get|post|put|patch|delete):\s*$/', $trim, $m)) {
        $has = false;
        for ($j = $i + 1; $j < $count; $j++) {
            $next = rtrim($lines[$j], "\r\n");
            if (preg_match('/^    (get|post|put|patch|delete):\s*$/', $next) || preg_match('/^  \//', $next) || preg_match('/^components:/', $next)) {
                break;
            }
            if (str_contains($next, 'operationId:')) {
                $has = true;
                break;
            }
        }
        if ($has) {
            continue;
        }
        $id = operationId(strtoupper($m[1]), $currentPath);
        $n = 2;
        $base = $id;
        while (isset($ids[$id])) {
            $id = $base.$n;
            $n++;
        }
        $ids[$id] = true;
        $eol = str_ends_with($lines[$i], "\r\n") ? "\r\n" : "\n";
        $out[] = '      operationId: '.$id.$eol;
    }
}
file_put_contents($path, implode('', $out));
echo "operationIds assigned\n";

function operationId(string $method, string $path): string
{
    $id = strtolower($method);
    foreach (explode('/', trim($path, '/')) as $part) {
        if ($part === '') {
            continue;
        }
        if (str_starts_with($part, '{')) {
            $id .= 'By'.ucfirst(trim($part, '{}'));
        } else {
            $id .= str_replace(['-', '_'], '', ucwords($part, '-_'));
        }
    }

    return $id;
}
