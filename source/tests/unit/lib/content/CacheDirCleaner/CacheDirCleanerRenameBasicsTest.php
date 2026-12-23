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

class CacheDirCleanerRenameBasicsTest extends TestCase
{
    private string $testDir;
    private string $cacheDir;
    private string $outsideDir;
    private string $targetDir;
    private string $trashDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/cache_dir_cleaner_rename_test_' . uniqid();
        $this->cacheDir = $this->testDir . '/cache';
        $this->outsideDir = $this->testDir . '/outside';
        $this->targetDir = $this->cacheDir . '/users/GET';
        $this->trashDir = $this->cacheDir . '/.tent-trash';
        mkdir($this->cacheDir, 0777, true);
        mkdir($this->outsideDir, 0777, true);
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        if (is_link($this->trashDir)) {
            unlink($this->trashDir);
        }
        FileSystemUtils::removeDirRecursive($this->testDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testMovesTargetIntoTrashAndDeletesIt()
    {
        $this->buildTree([$this->targetDir . '/entry.body', $this->targetDir . '/nested/deep.body']);
        $cleaner = $this->seamedCleaner();
        $logger = $this->captureLogs();

        $cleaner->clean('collection', '/users');

        $this->assertCount(1, $cleaner->renames);
        [$from, $to] = $cleaner->renames[0];
        $this->assertSame($this->targetDir, $from);
        $this->assertMatchesRegularExpression(
            '#^' . preg_quote($this->trashDir . '/', '#') . '\d+\.[0-9a-f]{16}$#',
            $to
        );
        $this->assertSame([$to], $cleaner->walkedDirs);
        $this->assertDirectoryDoesNotExist($this->targetDir);
        $this->assertTrashIsEmpty();
        $this->assertSame([$this->clearedLine()], $logger->lines);
    }

    public function testNamesTrashEntryAfterTheCurrentTime()
    {
        $this->buildTree([$this->targetDir . '/entry.body']);
        $cleaner = $this->seamedCleaner(null, 1700000000);

        $cleaner->clean('collection', '/users');

        $this->assertStringStartsWith('1700000000.', basename($cleaner->renames[0][1]));
    }

    public function testCustomTargetIsInvalidatedThroughTheTrash()
    {
        $dir = $this->cacheDir . '/games.json/GET';
        $this->buildTree([$dir . '/entry.body']);
        $cleaner = $this->seamedCleaner();

        $cleaner->cleanPath('/games.json');

        $this->assertSame($dir, $cleaner->renames[0][0]);
        $this->assertDirectoryDoesNotExist($dir);
        $this->assertTrashIsEmpty();
    }

    public function testReusesExistingTrashFolder()
    {
        mkdir($this->trashDir);
        $this->buildTree([$this->targetDir . '/entry.body']);
        $logger = $this->captureLogs();

        $this->seamedCleaner()->clean('collection', '/users');

        $this->assertDirectoryDoesNotExist($this->targetDir);
        $this->assertTrashIsEmpty();
        $this->assertSame([$this->clearedLine()], $logger->lines);
    }

    public function testDeeperTrashNameIsCleanedNormally()
    {
        $dir = $this->cacheDir . '/users/.tent-trash/GET';
        $this->buildTree([$dir . '/entry.body']);

        $this->seamedCleaner()->cleanPath('/users/.tent-trash');

        $this->assertDirectoryDoesNotExist($dir);
    }

    /**
     * Builds a cleaner recording its renames and walks.
     *
     * `$onRename` replaces the rename, `$time` freezes the clock and `$onWalk`
     * is called before each walk attempt.
     */
    private function seamedCleaner(
        ?\Closure $onRename = null,
        ?int $time = null,
        ?\Closure $onWalk = null
    ): CacheDirCleaner {
        $location = new FolderLocation($this->cacheDir);

        return new class ($location, $onRename, $time, $onWalk) extends CacheDirCleaner {
            public array $renames = [];
            public array $walkedDirs = [];

            public function __construct(
                FolderLocation $location,
                private ?\Closure $onRename,
                private ?int $time,
                private ?\Closure $onWalk
            ) {
                parent::__construct($location);
            }

            protected function renameDir(string $from, string $to): bool
            {
                $this->renames[] = [$from, $to];

                return $this->onRename ? ($this->onRename)($from, $to) : parent::renameDir($from, $to);
            }

            protected function now(): int
            {
                return $this->time ?? parent::now();
            }

            protected function createIterator(string $dir): \Iterator
            {
                $this->walkedDirs[] = $dir;
                if ($this->onWalk) {
                    ($this->onWalk)($dir);
                }

                return parent::createIterator($dir);
            }
        };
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
        $this->assertDirectoryExists($this->trashDir);
        $this->assertSame([], array_values(array_diff(scandir($this->trashDir), ['.', '..'])));
    }
}
