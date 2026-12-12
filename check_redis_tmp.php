<?php

require __DIR__ . '/vendor/autoload.php';

$r = new Redis();
$ok = $r->connect('127.0.1.22', 6379);
echo 'connect: ' . var_export($ok, true) . PHP_EOL;
echo 'ping: ' . var_export($r->ping(), true) . PHP_EOL;
echo 'info version: ' . $r->info()['redis_version'] . PHP_EOL;
$r->zAdd('online:characters', time(), '1');
echo 'count: ' . $r->zCount('online:characters', time() - 300, '+inf') . PHP_EOL;
$r->del('online:characters');
echo 'OK' . PHP_EOL;
