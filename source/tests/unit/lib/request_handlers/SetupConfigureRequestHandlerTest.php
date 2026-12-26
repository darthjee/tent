<?php

namespace Tent\Tests\RequestHandlers;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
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
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        Logger::setInstance(new LoggerInstance());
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

    /**
     * @dataProvider unbuildableRuleProvider
     */
    public function testReturns400WithDetailsWhenARuleCannotBeBuilt(array $rule, string $message): void
    {
        $response = $this->call((string) json_encode(['rules' => [$rule]]));

        $this->assertRejected([['rule' => 0, 'message' => $message]], $response);
    }

    public static function unbuildableRuleProvider(): array
    {
        $proxy = ['type' => 'proxy', 'host' => 'http://api:80'];
        $withMiddleware = fn (array $middleware) => ['handler' => $proxy, 'middlewares' => [$middleware]];
        $redirect = 'Tent\\Middlewares\\RedirectMiddleware';
        $filter = 'Tent\\Middlewares\\FilterQueryParamsMiddleware';

        return [
            'blank redirect pattern' => [
                $withMiddleware(['class' => $redirect, 'pattern' => '', 'replacement' => '/new']),
                'Redirect pattern must be a non-empty string.',
            ],
            'invalid redirect pattern' => [
                $withMiddleware(['class' => $redirect, 'pattern' => '/old', 'replacement' => '/new']),
                "Invalid redirect pattern '/old'.",
            ],
            'invalid mode' => [
                $withMiddleware(['class' => $filter, 'params' => ['page'], 'mode' => 'other']),
                "Invalid mode 'other', expected 'allow' or 'deny'",
            ],
            'blank mode' => [
                $withMiddleware(['class' => $filter, 'params' => ['page'], 'mode' => '']),
                "Invalid mode '', expected 'allow' or 'deny'",
            ],
            'unknown handler type' => [
                ['handler' => ['type' => 'unknown']],
                'Unknown handler type: unknown',
            ],
            'unknown matcher type' => [
                ['handler' => $proxy, 'matchers' => [['uri' => '/', 'type' => 'unknown']]],
                "Unknown matcher type 'unknown'.",
            ],
            'unknown handler class' => [
                ['handler' => ['class' => 'Tent\\Unknown']],
                'rule could not be built',
            ],
            'unknown middleware class' => [
                $withMiddleware(['class' => 'Tent\\Unknown']),
                'rule could not be built',
            ],
        ];
    }

    public function testReturns400WithoutLeakingTheMessageOfATypeError(): void
    {
        $rule = ['handler' => ['type' => 'proxy', 'host' => 'http://api:80'], 'name' => ['not', 'a', 'string']];

        $response = $this->call((string) json_encode(['rules' => [$rule]]));

        $this->assertRejected([['rule' => 0, 'message' => 'rule could not be built']], $response);
    }

    public function testReturns400WhenARequiredAttributeIsMissing(): void
    {
        $rule = [
            'handler' => ['type' => 'proxy', 'host' => 'http://api:80'],
            'middlewares' => [['class' => 'Tent\\Middlewares\\RenameHeaderMiddleware']],
        ];

        // Outside of PHPUnit, the missing key only warns before the TypeError.
        set_error_handler(fn () => true, E_WARNING);
        try {
            $response = $this->call((string) json_encode(['rules' => [$rule]]));
        } finally {
            restore_error_handler();
        }

        $this->assertRejected([['rule' => 0, 'message' => 'rule could not be built']], $response);
    }

    public function testReturns400ListingEveryBrokenRule(): void
    {
        $response = $this->call((string) json_encode(['rules' => [
            'first' => ['handler' => ['type' => 'unknown']],
            'second' => ['handler' => ['type' => 'proxy', 'host' => 'http://api:80']],
            'third' => ['handler' => ['type' => 'other']],
        ]]));

        $this->assertRejected([
            ['rule' => 0, 'message' => 'Unknown handler type: unknown'],
            ['rule' => 2, 'message' => 'Unknown handler type: other'],
        ], $response);
    }

    public function testReturns200ForTheWizardRulesFixture(): void
    {
        $response = $this->call((string) file_get_contents(__DIR__ . '/../../../fixtures/setup/wizard_rules.json'));

        $this->assertEquals(200, $response->httpCode());
        $this->assertFileExists($this->configurationFilePath);
    }

    private function assertRejected(array $details, $response): void
    {
        $this->assertEquals(400, $response->httpCode());
        $this->assertSame(
            ['error' => 'invalid_configuration', 'details' => $details],
            json_decode($response->body(), true)
        );
        $this->assertFileDoesNotExist($this->lockMarkerPath);
        $this->assertFileDoesNotExist($this->configurationFilePath);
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
