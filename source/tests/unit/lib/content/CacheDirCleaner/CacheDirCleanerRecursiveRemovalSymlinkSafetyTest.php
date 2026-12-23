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

class CacheDirCleanerRecursiveRemovalSymlinkSafetyTest extends TestCase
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

    public function testSymlinkInsideTreeIsRemovedAndTargetUntouched()
    {
        $target = $this->outsideDir . '/target.body';
        $link = $this->targetDir . '/link.body';
        $this->buildTree([$target]);
        mkdir($this->targetDir, 0777, true);
        symlink($target, $link);
        $cleaner = new CacheDirCleaner(new FolderLocation($this->cacheDir));

        $cleaner->clean('collection', '/users');

        $this->assertDirectoryDoesNotExist($this->targetDir);
        $this->assertTrashIsEmpty();
        $this->assertStringEqualsFile($target, 'content');
    }

    public function testSymlinkedRootIsUnlinkedAndTargetUntouched()
    {
        $this->buildTree([$this->outsideDir . '/entry.body', $this->outsideDir . '/nested/deep.body']);
        mkdir(dirname($this->targetDir), 0777, true);
        symlink($this->outsideDir, $this->targetDir);
        $logger = $this->captureLogs();
        $cleaner = new CacheDirCleaner(new FolderLocation($this->cacheDir));

        $cleaner->clean('collection', '/users');

        $this->assertFalse(is_link($this->targetDir));
        $this->assertStringEqualsFile($this->outsideDir . '/entry.body', 'content');
        $this->assertStringEqualsFile($this->outsideDir . '/nested/deep.body', 'content');
        $this->assertSame([$this->clearedLine()], $logger->lines);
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

    private function clearedLine(): array
    {
        return ['debug', 'cache cleared — dir: ' . $this->targetDir];
    }

    private function assertTrashIsEmpty(): void
    {
        $trashDir = $this->cacheDir . '/.tent-trash';

        $this->assertDirectoryExists($trashDir);
        $this->assertSame([], array_values(array_diff(scandir($trashDir), ['.', '..'])));
    }
}
