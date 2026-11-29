<?php

use Tent\Models\Request;
use Tent\Models\Response;
use Tent\Service\OutputGuard;
use Tent\Service\RequestProcessor;
use Tent\Service\ResponseSender;

// Loaded and started first: nothing may reach the client before the headers.
require_once __DIR__ . '/lib/service/ServerErrorResponder.php';
require_once __DIR__ . '/lib/service/OutputGuard.php';

$guard = OutputGuard::fromEnvironment();
$guard->start();

require_once __DIR__ . '/loader.php';

/**
 * Sends the HTTP response to the client.
 *
 * @param Response $response The response to send.
 * @return void
 */
function send_response(Response $response)
{
    (new ResponseSender())->send($response);
}

// No try/finally on purpose: on failure the guard's buffer must stay open, so
// that PHP's "Uncaught ..." message and anything an operator's handler prints
// are dropped, and the guard's shutdown handler answers a 500.
$configFile = __DIR__ . '/configuration/configure.php';
if (file_exists($configFile)) {
    require_once $configFile;
}

$request = new Request();
$response = RequestProcessor::handleRequest($request);

$guard->discard();
send_response($response);
