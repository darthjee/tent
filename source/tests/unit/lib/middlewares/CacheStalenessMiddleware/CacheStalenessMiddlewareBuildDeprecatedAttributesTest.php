<?php

namespace Tent\Tests\Middlewares\CacheStalenessMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Middlewares\CacheStalenessMiddleware;
use Tent\Tests\Support\Log\CapturingLoggerInstance;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareBuildDeprecatedAttributesTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/cache_staleness_build_test_' . uniqid();
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->cacheDir);
        Logger::setInstance(new LoggerInstance());
    }

    /**
     * @dataProvider deprecatedAttributes
     */
    public function testBuildAcceptsDeprecatedAttributeAndLogsWarning(string $name, mixed $value)
    {
        $logger = $this->captureLogs();

        $middleware = CacheStalenessMiddleware::build($this->attributes([$name => $value]));

        $this->assertInstanceOf(CacheStalenessMiddleware::class, $middleware);
        $this->assertSame([['warn', $this->deprecationMessage($name)]], $logger->lines);
    }

    public static function deprecatedAttributes(): array
    {
        return [
            'mode' => ['mode', 'allow'],
            'excluded_headers' => ['excluded_headers', ['X-Custom']],
            'additional_excluded_headers' => ['additional_excluded_headers', ['X-Custom']],
            'allowed_headers' => ['allowed_headers', ['Content-Type']],
        ];
    }

    public function testBuildLogsASingleWarningNamingEveryDeprecatedAttributePresent()
    {
        $logger = $this->captureLogs();

        CacheStalenessMiddleware::build($this->attributes([
            'allowed_headers' => ['Content-Type'],
            'excluded_headers' => [],
            'mode' => 'deny',
        ]));

        $this->assertSame(
            [['warn', $this->deprecationMessage('mode, excluded_headers, allowed_headers')]],
            $logger->lines
        );
    }

    public function testBuildWarnsWhenADeprecatedAttributeIsPresentWithNullValue()
    {
        $logger = $this->captureLogs();

        CacheStalenessMiddleware::build($this->attributes(['excluded_headers' => null]));

        $this->assertSame([['warn', $this->deprecationMessage('excluded_headers')]], $logger->lines);
    }

    public function testBuildLogsNothingWithoutDeprecatedAttributes()
    {
        $logger = $this->captureLogs();

        CacheStalenessMiddleware::build($this->attributes(['evictOn' => ['4xx']]));

        $this->assertSame([], $logger->lines);
    }

    public function testBuildDoesNotValidateDeprecatedMode()
    {
        $middleware = CacheStalenessMiddleware::build($this->attributes(['mode' => 'invalid']));

        $this->assertInstanceOf(CacheStalenessMiddleware::class, $middleware);
    }

    public function testBuildDoesNotRequireAllowedHeadersInDeprecatedAllowMode()
    {
        $middleware = CacheStalenessMiddleware::build($this->attributes(['mode' => 'allow']));

        $this->assertInstanceOf(CacheStalenessMiddleware::class, $middleware);
    }

    private function captureLogs(): CapturingLoggerInstance
    {
        $logger = new CapturingLoggerInstance();
        Logger::setInstance($logger);

        return $logger;
    }

    private function deprecationMessage(string $names): string
    {
        return '[deprecated] - CacheStalenessMiddleware ignores option(s): ' . $names .
            ' — the cache refresh uses the header filter of FileCacheMiddleware; ' .
            'they will be removed in the next major version';
    }

    private function attributes(array $extra = []): array
    {
        return array_merge([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
        ], $extra);
    }
}
