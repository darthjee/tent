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

class CacheStalenessMiddlewareSentinelSafetyTest extends TestCase
{
    private const TTL = 300;
    private const UNREADABLE_MESSAGE = '[stale] - refresh sentinel unreadable, leaving it in place — uri: /users';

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

    public function testSentinelIsARegularFileNotWritableByOthers()
    {
        $this->buildMiddleware()->processResponse($this->request->response());

        $this->assertSame([['link' => false, 'file' => true, 'mode' => 0644]], $this->scheduled);
        $this->assertFileDoesNotExist($this->sentinel);
    }

    public function testSentinelReplacesADanglingLinkWithoutCreatingItsTarget()
    {
        symlink($this->outsideFile, $this->sentinel);

        $this->buildMiddleware()->processResponse($this->request->response());

        $this->assertSame([['link' => false, 'file' => true, 'mode' => 0644]], $this->scheduled);
        $this->assertFileDoesNotExist($this->outsideFile);
    }

    public function testLinkToAnExistingOutsideFileDebouncesWithoutTouchingIt()
    {
        file_put_contents($this->outsideFile, 'untouched');
        symlink($this->outsideFile, $this->sentinel);

        $this->buildMiddleware()->processResponse($this->request->response());

        // 'untouched' is not a timestamp: the sentinel is dated by the modification time of
        // the link target, which was just written, hence it is fresh.
        $this->assertSame([], $this->scheduled);
        $this->assertStringEqualsFile($this->outsideFile, 'untouched');
    }

    public function testOnlyTheStartOfAnOversizedSentinelIsRead()
    {
        // Read as a whole, the content would be a current timestamp, and would debounce.
        $this->leaveSentinel(str_repeat(' ', 32) . time(), -3600);
        $before = time();

        $this->buildMiddleware(self::TTL)->processResponse($this->request->response());

        $this->assertTakenOverSince($before);
    }

    public function disabledTtlProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    /**
     * @dataProvider disabledTtlProvider
     */
    public function testDisabledTtlNeverTakesASentinelOver(int $ttl)
    {
        $written = $this->leaveSentinel(-86400, -86400);

        $this->buildMiddleware($ttl)->processResponse($this->request->response());

        $this->assertSame([], $this->scheduled);
        $this->assertStringEqualsFile($this->sentinel, $written);
    }

    public function testFifoSentinelIsNeverRead()
    {
        if (!function_exists('posix_mkfifo')) {
            $this->markTestSkipped('posix_mkfifo() is not available');
        }

        $this->assertTrue(posix_mkfifo($this->fifo, 0644));
        // Both ends stay open, so reading neither blocks on open nor loses the content: it
        // would find an ancient timestamp, and take the sentinel over. The content fills the
        // 32 bytes read limit, as a shorter one would leave such a read waiting for more.
        $this->fifoHandle = fopen($this->fifo, 'r+');
        fwrite($this->fifoHandle, str_pad('1000', 32));
        touch($this->fifo, time());
        symlink($this->fifo, $this->sentinel);

        $middleware = $this->buildMiddleware(self::TTL);
        $middleware->processResponse($this->request->response());

        $this->assertSame([], $this->scheduled);

        // Neither is it read when releasing: the refresh owning 1000 would then remove it.
        $logger = new CapturingLoggerInstance();
        Logger::setInstance($logger);
        $this->invokePrivate($middleware, 'releaseSentinel', $this->sentinel, 1000, '/users', time());

        $this->assertTrue(is_link($this->sentinel));
        $this->assertSame([['debug', self::UNREADABLE_MESSAGE]], $logger->lines);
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

    /**
     * Asserts that one refresh was scheduled, with the sentinel rewritten at that time, and
     * that it ran, removing the sentinel.
     */
    private function assertTakenOverSince(int $since): void
    {
        $this->assertCount(1, $this->scheduled);
        $this->assertTrue(ctype_digit($this->scheduledContents[0]));
        $this->assertGreaterThanOrEqual($since, (int) $this->scheduledContents[0]);
        $this->assertLessThanOrEqual(time(), (int) $this->scheduledContents[0]);
        $this->assertSame(1, $this->refreshes);
        $this->assertFileDoesNotExist($this->sentinel);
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
