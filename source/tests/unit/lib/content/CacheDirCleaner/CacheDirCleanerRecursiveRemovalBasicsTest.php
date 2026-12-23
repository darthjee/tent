<?php

namespace Tent\Tests\Content\CacheDirCleaner;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Content\CacheDirCleaner;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Models\FolderLocation;
use Tent\Tests\Support\Log\CapturingLoggerInstance;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheDirCleanerRecursiveRemovalBasicsTest extends TestCase
{
    private string $testDir;
    private string $cacheDir;
    private string $outsideDir;
    private string $targetDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/cache_dir_cleaner_removal_test_' . uniqid();
        $this->cacheDir = $this->testDir . '/cache';
        $this->outsideDir = $this->testDir . '/outside';
        $this->targetDir = $this->cacheDir . '/users/GET';
        mkdir($this->cacheDir, 0777, true);
        mkdir($this->outsideDir, 0777, true);
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->testDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testDeletingDirThatNoLongerExistsIsSilentNoOp()
    {
        $logger = $this->captureLogs();
        $cleaner = new CacheDirCleaner(new FolderLocation($this->cacheDir));

        $cleaner->clean('collection', '/users');
        $cleaner->cleanPath('/users');

        $this->assertSame([], $logger->lines);
        $this->assertDirectoryDoesNotExist($this->targetDir);
    }

    public function testRefusesPathOutsideCacheLocation()
    {
        $this->buildTree([$this->outsideDir . '/GET/entry.body']);
        $escapingLocation = new FolderLocation($this->cacheDir . '/users/../..');
        $logger = $this->captureLogs();
        $cleaner = new CacheDirCleaner($escapingLocation);

        $cleaner->clean('collection', 'outside');
        $cleaner->cleanPath('outside');

        $this->assertFileExists($this->outsideDir . '/GET/entry.body');
        $this->assertSame([], $logger->lines);
    }

    public function testResolvedPathThatIsAFileIsLeftUntouched()
    {
        $this->buildTree([$this->targetDir]);
        $logger = $this->captureLogs();
        $cleaner = new CacheDirCleaner(new FolderLocation($this->cacheDir));

        $cleaner->clean('collection', '/users');

        $this->assertStringEqualsFile($this->targetDir, 'content');
        $this->assertSame([], $logger->lines);
    }

    private function buildTree(array $files): void
    {
        foreach ($files as $file) {
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0777, true);
            }
            file_put_contents($file, 'content');
        }
    }

    private function captureLogs(): CapturingLoggerInstance
    {
        $logger = new CapturingLoggerInstance();
        Logger::setInstance($logger);

        return $logger;
    }
}
