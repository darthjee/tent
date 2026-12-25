<?php

namespace Tent\Tests\RequestHandlers;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Models\ProcessingRequest;
use Tent\Models\Request;
use Tent\RequestHandlers\SetupConfigureRequestHandler;
use Tent\Service\ConfigurationLock;
use Tent\Tests\Support\Utils\FileSystemUtils;

class SetupConfigureRequestHandlerTest extends TestCase
{
    private string $configurationDir;
    private string $lockMarkerPath;
    private string $configurationFilePath;

    protected function setUp(): void
    {
        $this->configurationDir = sys_get_temp_dir() . '/setup_configure_test_' . uniqid();
        mkdir($this->configurationDir);
        $this->lockMarkerPath = $this->configurationDir . '/.configured';
        $this->configurationFilePath = $this->configurationDir . '/configuration.json';
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->configurationDir);
    }

    public function testReturns400OnInvalidJsonBodyAndNeverTouchesTheLock(): void
    {
        $response = $this->call('{not valid json');

        $this->assertEquals(400, $response->httpCode());
        $this->assertSame(['error' => 'invalid_configuration'], json_decode($response->body(), true));
        $this->assertFileDoesNotExist($this->lockMarkerPath);
        $this->assertFileDoesNotExist($this->configurationFilePath);
    }

    public function testReturns400WhenRulesKeyIsMissingAndNeverTouchesTheLock(): void
    {
        $response = $this->call(json_encode(['notRules' => []]));

        $this->assertEquals(400, $response->httpCode());
        $this->assertSame(['error' => 'invalid_configuration'], json_decode($response->body(), true));
        $this->assertFileDoesNotExist($this->lockMarkerPath);
    }

    public function testReturns400WhenARuleHasNoHandlerTypeOrClassAndNeverTouchesTheLock(): void
    {
        $response = $this->call(json_encode(['rules' => [['handler' => ['location' => '/tmp']]]]));

        $this->assertEquals(400, $response->httpCode());
        $this->assertSame(['error' => 'invalid_configuration'], json_decode($response->body(), true));
        $this->assertFileDoesNotExist($this->lockMarkerPath);
    }

    public function testReturns409WhenTheLockWasAlreadyClaimedAndNeverWritesTheConfiguration(): void
    {
        // Stands in for a concurrent request that already won the race.
        file_put_contents($this->lockMarkerPath, '');

        $response = $this->call($this->validBody());

        $this->assertEquals(409, $response->httpCode());
        $this->assertSame(['error' => 'already_configured'], json_decode($response->body(), true));
        $this->assertFileDoesNotExist($this->configurationFilePath);
    }

    public function testReturns200WritesConfigurationAndFinalizesTheLockOnSuccess(): void
    {
        $response = $this->call($this->validBody());

        $this->assertEquals(200, $response->httpCode());
        $this->assertSame(['configured' => true], json_decode($response->body(), true));

        $this->assertFileExists($this->configurationFilePath);
        $written = json_decode((string) file_get_contents($this->configurationFilePath), true);
        $this->assertSame(json_decode($this->validBody(), true), $written);

        $this->assertFileExists($this->lockMarkerPath);
        $marker = json_decode((string) file_get_contents($this->lockMarkerPath), true);
        $this->assertSame('setup-wizard', $marker['method']);
        $this->assertArrayHasKey('configuredAt', $marker);
    }

    public function testReturns500WhenTheLockMarkerCannotBeCreated(): void
    {
        // A nonexistent directory also fails when the tests run as root.
        $this->configurationDir .= '/missing';
        $this->configurationFilePath = $this->configurationDir . '/configuration.json';

        $response = $this->call($this->validBody());

        $this->assertEquals(500, $response->httpCode());
        $this->assertSame(['error' => 'configuration_not_writable'], json_decode($response->body(), true));
        $this->assertDirectoryDoesNotExist($this->configurationDir);

        $this->configurationDir = dirname($this->configurationDir);
    }

    public function testReturns500AndReleasesTheLockWhenTheConfigurationCannotBeWritten(): void
    {
        // A file cannot be renamed over a directory.
        mkdir($this->configurationFilePath);

        $response = $this->call($this->validBody());

        $this->assertEquals(500, $response->httpCode());
        $this->assertSame(['error' => 'configuration_not_writable'], json_decode($response->body(), true));
        $this->assertFileDoesNotExist($this->lockMarkerPath);
    }

    private function validBody(): string
    {
        return (string) json_encode([
            'rules' => [
                [
                    'name' => 'api',
                    'handler' => ['type' => 'proxy', 'host' => 'http://api:80'],
                    'matchers' => [['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']],
                ],
            ],
        ]);
    }

    private function call(string $body)
    {
        $handler = new SetupConfigureRequestHandler(
            new ConfigurationLock($this->configurationDir),
            $this->configurationFilePath
        );
        $request = new Request(['requestMethod' => 'POST', 'requestPath' => '/api/setup/configure', 'body' => $body]);

        return $handler->handleRequest(new ProcessingRequest(['request' => $request]));
    }
}
