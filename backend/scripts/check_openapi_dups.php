<?php

$lines = file(dirname(__DIR__, 2).'/docs/openapi.yaml');
$paths = [];
$dups = [];
foreach ($lines as $i => $line) {
    if (preg_match('/^  (\/[^:]+):\s*$/', $line, $m)) {
        if (isset($paths[$m[1]])) {
            $dups[] = $m[1].' @'.($i + 1).' first '.$paths[$m[1]];
        } else {
            $paths[$m[1]] = $i + 1;
        }
    }
}
echo 'paths '.count($paths).' dups '.count($dups).PHP_EOL;
echo implode(PHP_EOL, $dups).PHP_EOL;
