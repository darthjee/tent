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
use Tent\Tests\Support\Log\CapturingLoggerInstance;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareSentinelLoggingTest extends TestCase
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

    public function testTakeoverIsLoggedOnceAsAWarning()
    {
        $this->leaveSentinel(-3600, -3600);
        $logger = new CapturingLoggerInstance();
        Logger::setInstance($logger);

        $this->buildMiddleware(self::TTL)->processResponse($this->request->response());

        $warnings = $this->messagesAt($logger, 'warn');
        $this->assertCount(1, $warnings);
        $this->assertMatchesRegularExpression(
            '#^\[stale\] - refresh sentinel expired \(refresh crashed or slower than TTL\), ' .
            'taking over — uri: /users, age: 36\d\d, sentinelTtlSeconds: 300$#',
            $warnings[0]
        );
    }

    public function testDebounceIsLoggedAsDebugWithoutAWarning()
    {
        $this->leaveSentinel(-100, 0);
        $logger = new CapturingLoggerInstance();
        Logger::setInstance($logger);

        $this->buildMiddleware(self::TTL)->processResponse($this->request->response());

        $this->assertContains(
            '[stale] - refresh already in progress, skipping — uri: /users',
            $this->messagesAt($logger, 'debug')
        );
        $this->assertSame([], $this->messagesAt($logger, 'warn'));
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

    /**
     * Leaves a sentinel behind, as a previous refresh would.
     *
     * @param int|string $content     A timestamp, as an offset from now, or a literal content.
     * @param int        $mtimeOffset The modification time, as an offset from now.
     * @return string The written content.
     */
    private function leaveSentinel(int|string $content, int $mtimeOffset): string
    {
        $content = is_int($content) ? (string) (time() + $content) : $content;
        file_put_contents($this->sentinel, $content);
        touch($this->sentinel, time() + $mtimeOffset);

        return $content;
    }

    private function messagesAt(CapturingLoggerInstance $logger, string $level): array
    {
        $lines = array_filter($logger->lines, fn (array $line) => $line[0] === $level);

        return array_column($lines, 1);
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
