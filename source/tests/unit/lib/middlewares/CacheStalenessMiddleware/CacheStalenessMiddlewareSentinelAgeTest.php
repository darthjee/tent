<?php

namespace Tent\Tests\Middlewares\CacheStalenessMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Content\CacheHit;
use Tent\Content\ExcludedHeaderFilter;
use Tent\Content\FileCache;
use Tent\Http\HttpClientInterface;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Middlewares\CacheStalenessMiddleware;
use Tent\Models\FolderLocation;
use Tent\Models\ProcessingRequest;
use Tent\Models\Response;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareSentinelAgeTest extends TestCase
{
    private const TTL = 300;

    private string $testDir;
    private string $outsideFile;
    private string $fifo;
    private FolderLocation $location;
    private ProcessingRequest $request;
    private string $sentinel;
    private int $umask;

    /**
     * @var array State of the sentinel observed each time a refresh was scheduled.
     */
    private array $scheduled = [];

    /**
     * @var array Content of the sentinel observed each time a refresh was scheduled.
     */
    private array $scheduledContents = [];

    /**
     * @var integer Number of upstream requests performed by refreshes.
     */
    private int $refreshes = 0;

    /**
     * @var resource|null Handle keeping both ends of a FIFO open.
     */
    private $fifoHandle = null;

    protected function setUp(): void
    {
        $this->umask = umask();
        $this->testDir = sys_get_temp_dir() . '/cache_staleness_sentinel_test_' . uniqid();
        $this->outsideFile = $this->testDir . '/outside/file';
        $this->fifo = $this->testDir . '/outside/fifo';
        mkdir($this->testDir . '/cache', 0755, true);
        mkdir($this->testDir . '/outside', 0755, true);
        $this->location = new FolderLocation($this->testDir . '/cache');
        Logger::setInstance(new NullLoggerInstance());
        $this->request = $this->buildStaleRequest();
        $this->sentinel = (new FileCache($this->request, $this->location))->metaFilePath() . '.refreshing';
        umask(0000);
    }

    protected function tearDown(): void
    {
        umask($this->umask);

        if (is_resource($this->fifoHandle)) {
            fclose($this->fifoHandle);
        }

        // removeDirRecursive() only removes files, links and directories.
        if (file_exists($this->fifo)) {
            unlink($this->fifo);
        }

        FileSystemUtils::removeDirRecursive($this->testDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function freshnessProvider(): array
    {
        // TTL, age and whether the sentinel is fresh.
        return [
            'unknown age' => [self::TTL, null, true],
            'zero TTL' => [0, 86400, true],
            'negative TTL' => [-1, 86400, true],
            'negative TTL, zero age' => [-1, 0, true],
            'age equal to the TTL' => [self::TTL, self::TTL, true],
            'age over the TTL' => [self::TTL, self::TTL + 1, false],
            'negative age' => [self::TTL, -30, true],
        ];
    }

    /**
     * @dataProvider freshnessProvider
     */
    public function testIsFresh(int $ttl, ?int $age, bool $expected)
    {
        $this->assertSame($expected, $this->invokePrivate($this->buildMiddleware($ttl), 'isFresh', $age));
    }

    public function testSentinelWhichCannotBeDatedHasNoAge()
    {
        $this->assertFileDoesNotExist($this->sentinel);

        $this->assertNull(
            $this->invokePrivate($this->buildMiddleware(), 'sentinelAge', $this->sentinel, time())
        );
    }

    public function entryAgeProvider(): array
    {
        // Current time and number of refreshes, for an entry stored at 1000 with a max age of 300.
        return [
            'age equal to the max age' => [1300, 0],
            'age over the max age' => [1400, 1],
        ];
    }

    /**
     * @dataProvider entryAgeProvider
     */
    public function testEntryAgeIsComputedAgainstTheClock(int $now, int $expectedRefreshes)
    {
        $this->setEntryTimestamp(1000);

        $this->buildMiddleware(clock: $this->fixedClock($now))->processResponse($this->request->response());

        $this->assertCount($expectedRefreshes, $this->scheduled);
    }

    public function testSentinelHoldsTheTimeOfTheClock()
    {
        $this->setEntryTimestamp(1000);

        $this->buildMiddleware(clock: $this->fixedClock(1400))->processResponse($this->request->response());

        $this->assertSame(['1400'], $this->scheduledContents);
    }

    public function testSentinelAgeEqualToTheTtlByTheClockDebounces()
    {
        $this->setEntryTimestamp(100);
        file_put_contents($this->sentinel, '1000');

        $this->buildMiddleware(60, $this->fixedClock(1060))->processResponse($this->request->response());

        $this->assertSame([], $this->scheduled);
        $this->assertStringEqualsFile($this->sentinel, '1000');
    }

    public function testSentinelAgeOverTheTtlByTheClockIsTakenOver()
    {
        $this->setEntryTimestamp(100);
        file_put_contents($this->sentinel, '1000');

        $this->buildMiddleware(60, $this->fixedClock(1061))->processResponse($this->request->response());

        $this->assertSame(['1061'], $this->scheduledContents);
        $this->assertSame(1, $this->refreshes);
    }

    private function sentinelState(): array
    {
        clearstatcache();

        return [
            'link' => is_link($this->sentinel),
            'file' => is_file($this->sentinel),
            'mode' => fileperms($this->sentinel) & 0777
        ];
    }

    private function invokePrivate(CacheStalenessMiddleware $middleware, string $name, mixed ...$arguments): mixed
    {
        $method = new \ReflectionMethod(CacheStalenessMiddleware::class, $name);
        $method->setAccessible(true);

        return $method->invoke($middleware, ...$arguments);
    }

    private function buildMiddleware(
        ?int $sentinelTtlSeconds = null,
        ?callable $clock = null,
        ?callable $scheduler = null,
        ?HttpClientInterface $httpClient = null
    ): CacheStalenessMiddleware {
        if ($httpClient === null) {
            $httpClient = $this->createMock(HttpClientInterface::class);
            $httpClient->method('request')
                ->willReturnCallback(function () {
                    $this->refreshes++;

                    return ['body' => 'fresh body', 'httpCode' => 200, 'headers' => []];
                });
        }

        return new CacheStalenessMiddleware(
            $this->location,
            300,
            'http://api:80',
            $httpClient,
            $scheduler ?? function (callable $task) {
                $this->scheduled[] = $this->sentinelState();
                $this->scheduledContents[] = is_file($this->sentinel) ? file_get_contents($this->sentinel) : null;
                $task();
            },
            sentinelTtlSeconds: $sentinelTtlSeconds,
            clock: $clock
        );
    }

    private function fixedClock(int $now): callable
    {
        return fn (): int => $now;
    }

    /**
     * Rewrites the timestamp of the served cache entry.
     */
    private function setEntryTimestamp(int $timestamp): void
    {
        $metaFile = $this->request->cacheHit()->cache()->metaFilePath();
        $meta = json_decode(file_get_contents($metaFile), true);
        $meta['timestamp'] = $timestamp;
        file_put_contents($metaFile, json_encode($meta));
    }

    private function buildStaleRequest(): ProcessingRequest
    {
        $request = new ProcessingRequest([
            'requestPath' => '/users',
            'requestMethod' => 'GET',
            'headers' => [],
            'query' => ''
        ]);
        $response = new Response([
            'body' => 'stale body',
            'httpCode' => 200,
            'headers' => [],
            'request' => $request
        ]);
        $cache = new FileCache($request, $this->location);
        $cache->store($response);

        $meta = json_decode(file_get_contents($cache->metaFilePath()), true);
        $meta['timestamp'] = time() - 1000;
        file_put_contents($cache->metaFilePath(), json_encode($meta));
        $request->setResponse($response);
        $request->setCacheHit(new CacheHit($cache, new ExcludedHeaderFilter([])));

        return $request;
    }
}
