<?php

// Configuration of the end-to-end harness (see harness/run.sh). It is mounted
// into every harness Tent service. Keep it free of any output of its own: the
// only stray output must be the one SmokeOutputMiddleware emits on purpose.

use Tent\Configuration;

// There is no runtime autoload for harness classes.
require_once __DIR__ . '/SmokeOutputMiddleware.php';

Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://httpbin:80',
        'cache' => false
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/', 'type' => 'begins_with']
    ],
    'prependMiddlewares' => [
        ['class' => 'Harness\SmokeOutputMiddleware']
    ]
]);
