<?php

namespace Tent\Tests\RequestHandlers;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Models\ProcessingRequest;
use Tent\Models\Request;
use Tent\RequestHandlers\SetupStatusRequestHandler;
use Tent\Service\ConfigurationLock;
use Tent\Tests\Support\Utils\FileSystemUtils;

class SetupStatusRequestHandlerTest extends TestCase
{
    private string $configurationDir;

    protected function setUp(): void
    {
        $this->configurationDir = sys_get_temp_dir() . '/setup_status_test_' . uniqid();
        mkdir($this->configurationDir);
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->configurationDir);
    }

    public function testReturns200WithConfiguredFalseWhenUnconfigured(): void
    {
        $handler = new SetupStatusRequestHandler(new ConfigurationLock($this->configurationDir));

        $response = $this->call($handler);

        $this->assertEquals(200, $response->httpCode());
        $this->assertSame(['configured' => false], json_decode($response->body(), true));
    }

    public function testReflectsLockStateLiveOnEveryCall(): void
    {
        $lock = new ConfigurationLock($this->configurationDir);
        $handler = new SetupStatusRequestHandler($lock);

        $this->assertSame(['configured' => false], json_decode($this->call($handler)->body(), true));

        file_put_contents($this->configurationDir . '/.configured', '{}');

        $this->assertSame(['configured' => true], json_decode($this->call($handler)->body(), true));
    }

    public function testBuildReadsConfigurationDirFromParams(): void
    {
        $handler = SetupStatusRequestHandler::build(['configurationDir' => $this->configurationDir]);

        $this->assertSame(['configured' => false], json_decode($this->call($handler)->body(), true));
    }

    private function call(SetupStatusRequestHandler $handler)
    {
        $request = new Request(['requestMethod' => 'GET', 'requestPath' => '/api/setup/status']);

        return $handler->handleRequest(new ProcessingRequest(['request' => $request]));
    }
}
