<?php

namespace Tent\Tests\Models\FileCache;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Content\FileCache;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Models\FolderLocation;
use Tent\Models\ProcessingRequest;
use Tent\Models\Response;
use Tent\Tests\Support\Cache\DummyRequestHasher;
use Tent\Tests\Support\Log\CapturingLoggerInstance;
use Tent\Tests\Support\Utils\FileSystemUtils;
use Tent\Tests\Support\Utils\PhpWarningCatcher;

/**
 * Boundaries assume the Linux limits: 255 bytes per name and a `PATH_MAX` of 4096,
 * out of which PHP accepts paths of 4094 bytes at most.
 */
class FileCacheOverlongPathBoundaryTest extends TestCase
{
    // Length of the `.tmp-<16 hex>` suffix of the temporary files.
    private const TEMPORARY_SUFFIX_LENGTH = 21;

    private const LONGEST_PATH = 4094;

    private string $parentDir;

    private string $cacheDir;

    private CapturingLoggerInstance $logger;

    private PhpWarningCatcher $catcher;

    protected function setUp(): void
    {
        $this->parentDir = sys_get_temp_dir() . '/filecache_overlong_path_test_' . uniqid();
        $this->cacheDir = $this->parentDir . '/cache';
        mkdir($this->cacheDir, 0777, true);

        $this->logger = new CapturingLoggerInstance();
        Logger::setInstance($this->logger);

        $this->catcher = new PhpWarningCatcher();
        $this->catcher->start();
    }

    protected function assertPostConditions(): void
    {
        $this->assertSame([], $this->catcher->warnings());
    }

    protected function tearDown(): void
    {
        $this->catcher->stop();
        FileSystemUtils::removeDirRecursive($this->parentDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testSegmentOf255BytesIsStored()
    {
        $cache = $this->buildCache('/a/' . str_repeat('s', 255));

        $this->assertStoredAndReadBack($cache);
    }

    public function testDerivedPathOfTheLongestLengthIsStored()
    {
        $cache = $this->buildCache($this->pathWithLongestDerivedFile(self::LONGEST_PATH));

        $this->assertSame(
            self::LONGEST_PATH,
            strlen($cache->metaFilePath()) + self::TEMPORARY_SUFFIX_LENGTH
        );
        $this->assertStoredAndReadBack($cache);
    }

    public function testHashOf224CharactersIsStored()
    {
        $cache = $this->buildCache('/a', 'GET', str_repeat('h', 224));

        $this->assertSame(255, strlen(basename($cache->metaFilePath())) + self::TEMPORARY_SUFFIX_LENGTH);
        $this->assertStoredAndReadBack($cache);
    }

    private function assertStoredAndReadBack(FileCache $cache): void
    {
        $cache->store($this->buildResponse());

        $this->assertTrue($cache->exists());
        $this->assertSame('cached body', $cache->content());
        $this->assertNotNull($cache->timestamp());
        $this->assertSame([], $this->logger->lines);
    }

    /**
     * Builds a path of short enough segments, for which the temporary file of the
     * metadata, with the default hash and the GET method, has the given length.
     */
    private function pathWithLongestDerivedFile(int $length): string
    {
        $file = $this->cacheDir . '//GET/' . hash('sha256', '') . '.meta.json';
        $remaining = $length - strlen($file) - self::TEMPORARY_SUFFIX_LENGTH;
        $segments = [];

        while ($remaining > 201) {
            $segments[] = str_repeat('s', 200);
            $remaining -= 201;
        }
        $segments[] = str_repeat('s', $remaining);

        return '/' . implode('/', $segments);
    }

    private function buildCache(string $path, string $method = 'GET', ?string $hash = null): FileCache
    {
        $request = new ProcessingRequest(['requestPath' => $path, 'requestMethod' => $method]);
        $hasher = $hash === null ? null : new DummyRequestHasher($hash);

        return new FileCache($request, new FolderLocation($this->cacheDir), $hasher);
    }

    private function buildResponse(): Response
    {
        return new Response([
            'body' => 'cached body',
            'httpCode' => 200,
            'headers' => ['Content-Type: text/plain']
        ]);
    }
}
