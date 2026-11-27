<?php

$path = dirname(__DIR__, 2).'/docs/openapi.yaml';
$lines = file($path);
$out = [];
$blocks = [];
$order = [];
$inPaths = false;
$current = null;
$buffer = [];

$flush = function () use (&$current, &$buffer, &$blocks, &$order): void {
    if ($current === null) {
        return;
    }
    if (! isset($blocks[$current])) {
        $blocks[$current] = $buffer;
        $order[] = $current;
    } else {
        // Drop the repeated path header; keep the new operations.
        $rest = $buffer;
        array_shift($rest);
        $blocks[$current] = array_merge($blocks[$current], $rest);
    }
    $buffer = [];
};

foreach ($lines as $line) {
    if (! $inPaths) {
        $out[] = $line;
        if (preg_match('/^paths:\s*$/', rtrim($line, "\r\n"))) {
            $inPaths = true;
        }

        continue;
    }
    if (preg_match('/^components:\s*$/', rtrim($line, "\r\n"))) {
        $flush();
        foreach ($order as $key) {
            foreach ($blocks[$key] as $blockLine) {
                $out[] = $blockLine;
            }
        }
        $inPaths = false;
        $out[] = $line;

        continue;
    }
    if (preg_match('/^  \/\S+:\s*$/', rtrim($line, "\r\n"))) {
        $flush();
        $current = rtrim($line, "\r\n");
        $buffer = [$line];

        continue;
    }
    if ($current === null) {
        $out[] = $line;

        continue;
    }
    $buffer[] = $line;
}

file_put_contents($path, implode('', $out));
echo "merged\n";
