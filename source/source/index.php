<?php

use Tent\Configuration;
use Tent\Log\Logger;
use Tent\Middlewares\SetPathMiddleware;
use Tent\Models\Request;
use Tent\Models\Response;
use Tent\RequestHandlers\SetupConfigureRequestHandler;
use Tent\RequestHandlers\SetupStatusRequestHandler;
use Tent\Service\ConfigurationLoader;
use Tent\Service\ConfigurationLock;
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
$configurationDir = __DIR__ . '/configuration';
$configFile = $configurationDir . '/configure.php';
$configurationJsonFile = $configurationDir . '/configuration.json';

// Checked on every request, before the branches, so that existing installs get
// the lock marker backfilled and setup stays closed once it is there.
$configurationLock = new ConfigurationLock($configurationDir);
$configured = $configurationLock->isConfigured();

if (file_exists($configFile)) {
    // Legacy path, untouched: a pre-existing install from before the
    // first-run configuration epic.
    require_once $configFile;
} elseif (file_exists($configurationJsonFile)) {
    ConfigurationLoader::loadFromFile($configurationJsonFile);
} elseif (!$configured) {
    // Unconfigured: register only the setup-only rules (no proxied routes).
    // They can never collide with a proxied route once configured, since
    // this branch only runs while neither configuration file nor the lock
    // marker exists, and they disappear entirely afterwards.
    Configuration::buildRule([
        'handler' => [
            'class' => SetupStatusRequestHandler::class,
            'configurationDir' => $configurationDir,
        ],
        'matchers' => [
            ['method' => 'GET', 'uri' => '/api/setup/status', 'type' => 'exact'],
        ],
    ]);
    Configuration::buildRule([
        'handler' => [
            'class' => SetupConfigureRequestHandler::class,
            'configurationDir' => $configurationDir,
        ],
        'matchers' => [
            ['method' => 'POST', 'uri' => '/api/setup/configure', 'type' => 'exact'],
        ],
    ]);
    // Serves the setup wizard's built assets. Registered after the two API
    // rules above so '/api/setup/*' still wins first-match.
    Configuration::buildRule([
        'handler' => ['type' => 'static', 'location' => __DIR__ . '/static/setup'],
        'matchers' => [['method' => 'GET', 'uri' => '/', 'type' => 'exact']],
        'middlewares' => [['class' => SetPathMiddleware::class, 'path' => '/index.html']],
    ]);
    Configuration::buildRule([
        'handler' => ['type' => 'static', 'location' => __DIR__ . '/static/setup'],
        'matchers' => [['method' => 'GET', 'uri' => '/', 'type' => 'begins_with']],
    ]);
} else {
    // Marked as configured with nothing to load: no rule at all, so that
    // setup is not reopened without an operator's action.
    Logger::warn(
        'Tent is marked as configured but no configuration file was found; delete '
        . $configurationLock->lockMarkerPath() . ' to reopen setup'
    );
}

$request = new Request();
$response = RequestProcessor::handleRequest($request);

$guard->discard();
send_response($response);
