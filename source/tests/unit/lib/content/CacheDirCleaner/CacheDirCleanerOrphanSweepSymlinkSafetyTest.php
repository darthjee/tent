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

class CacheDirCleanerOrphanSweepSymlinkSafetyTest extends TestCase
{
    private const NOW = 1700000000;
    private const OLD = '1699990000.0000000000000001';
    private const OTHER_OLD = '1699990001.0000000000000002';

    private string $testDir;
    private string $cacheDir;
    private string $outsideDir;
    private string $trashDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/cache_dir_cleaner_sweep_test_' . uniqid();
        $this->cacheDir = $this->testDir . '/cache';
        $this->outsideDir = $this->testDir . '/outside';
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

    public function testUnlinksTopLevelLinkWithoutFollowingIt()
    {
        mkdir($this->trashDir);
        file_put_contents($this->outsideDir . '/precious.txt', 'content');
        symlink($this->outsideDir, $this->trashDir . '/' . self::OLD);
        $logger = $this->captureLogs();

        $this->cleaner()->cleanPath('/users');

        $this->assertSame([], $this->trashEntries());
        $this->assertStringEqualsFile($this->outsideDir . '/precious.txt', 'content');
        $this->assertSame([$this->sweptLine(self::OLD)], $logger->lines);
    }

    public function testDoesNotFollowLinksNestedInAnOrphan()
    {
        $this->plantEntry(self::OLD);
        file_put_contents($this->outsideDir . '/precious.txt', 'content');
        symlink($this->outsideDir, $this->trashDir . '/' . self::OLD . '/link');

        $this->cleaner()->cleanPath('/users');

        $this->assertSame([], $this->trashEntries());
        $this->assertStringEqualsFile($this->outsideDir . '/precious.txt', 'content');
    }

    public function testRemovesOrphanWhichIsAPlainFile()
    {
        mkdir($this->trashDir);
        file_put_contents($this->trashDir . '/' . self::OLD, 'content');
        $logger = $this->captureLogs();

        $this->cleaner()->cleanPath('/users');

        $this->assertSame([], $this->trashEntries());
        $this->assertSame([$this->sweptLine(self::OLD)], $logger->lines);
    }

    public function testDoesNotSweepThroughASymlinkedTrash()
    {
        $orphan = $this->outsideDir . '/' . self::OLD . '/entry.body';
        mkdir(dirname($orphan));
        file_put_contents($orphan, 'content');
        symlink($this->outsideDir, $this->trashDir);
        $logger = $this->captureLogs();
        $cleaner = $this->cleaner();

        $cleaner->cleanPath('/users');
        $cleaner->clean('entity', '/users');

        $this->assertSame([], $cleaner->renames);
        $this->assertStringEqualsFile($orphan, 'content');
        $this->assertSame([], $logger->lines);
    }

    /**
     * Builds a cleaner with a frozen clock, recording its renames.
     *
     * `$onClaim` replaces the renames of entries already inside the trash and of
     * any other directory.
     */
    private function cleaner(?\Closure $onClaim = null): CacheDirCleaner
    {
        $location = new FolderLocation($this->cacheDir);

        return new class ($location, self::NOW, $onClaim) extends CacheDirCleaner {
            public array $renames = [];

            public function __construct(
                FolderLocation $location,
                private int $time,
                private ?\Closure $onClaim
            ) {
                parent::__construct($location);
            }

            protected function renameDir(string $from, string $to): bool
            {
                $this->renames[] = [$from, $to];

                return $this->onClaim ? ($this->onClaim)($from, $to) : parent::renameDir($from, $to);
            }

            protected function now(): int
            {
                return $this->time;
            }
        };
    }

    private function plantEntry(string $name): void
    {
        $dir = $this->trashDir . '/' . $name . '/nested';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/deep.body', 'content');
    }

    private function trashEntries(): array
    {
        return array_values(array_diff(scandir($this->trashDir), ['.', '..']));
    }

    private function captureLogs(): CapturingLoggerInstance
    {
        $logger = new CapturingLoggerInstance();
        Logger::setInstance($logger);

        return $logger;
    }

    private function sweptLine(string $name): array
    {
        return ['debug', 'cache trash orphan swept — entry: ' . $name];
    }
}
