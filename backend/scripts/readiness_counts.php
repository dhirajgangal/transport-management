<?php

$j = json_decode(file_get_contents(dirname(__DIR__, 2).'/docs/UI_V2_2_SCREEN_INVENTORY.json'), true);
$by = [];
foreach ($j['screens'] as $s) {
    $by[$s['app']][$s['readiness']] = ($by[$s['app']][$s['readiness']] ?? 0) + 1;
}
echo json_encode($by), PHP_EOL;
