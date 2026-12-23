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

class CacheDirCleanerRenameGuardTest extends TestCase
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

    /**
     * @dataProvider reservedPathProvider
     */
    public function testReservedCustomTargetIsIgnored(string $path)
    {
        $planted = $this->cacheDir . '/' . trim($path, '/') . '/GET/entry.body';
        mkdir($this->cacheDir . '/users');
        $this->buildTree([$planted]);
        $cleaner = $this->seamedCleaner();
        $logger = $this->captureLogs();

        $cleaner->cleanPath($path);

        $this->assertStringEqualsFile($planted, 'content');
        $this->assertSame([], $cleaner->renames);
        $this->assertSame([], $cleaner->walkedDirs);
        $this->assertSame([], $logger->lines);
    }

    public function reservedPathProvider(): array
    {
        return [
            'entry' => ['/.tent-trash/x'],
            'trash itself' => ['/.tent-trash'],
            'upper case' => ['/.TENT-TRASH/x'],
        ];
    }

    /**
     * @dataProvider unsafeReservedPathProvider
     */
    public function testReservedCustomTargetWithDotSegmentsIsRefusedAsUnsafe(string $path)
    {
        $planted = $this->cacheDir . '/' . trim($path, '/') . '/GET/entry.body';
        mkdir($this->cacheDir . '/users');
        $this->buildTree([$planted]);
        $cleaner = $this->seamedCleaner();
        $logger = $this->captureLogs();

        $cleaner->cleanPath($path);

        $this->assertStringEqualsFile($planted, 'content');
        $this->assertSame([], $cleaner->renames);
        $this->assertSame([], $cleaner->walkedDirs);
        $this->assertSame(
            [['warn', 'cache cleanup refused — path: ' . $path . ', reason: unsafe path']],
            $logger->lines
        );
    }

    public function unsafeReservedPathProvider(): array
    {
        return [
            'dot segment' => ['/./.tent-trash/x'],
            'parent segment' => ['/users/../.tent-trash/x'],
        ];
    }

    /**
     * @dataProvider reservedTargetProvider
     */
    public function testReservedCollectionAndEntityTargetsAreIgnored(string $target, string $resolved)
    {
        $planted = $this->cacheDir . $resolved . '/entry.body';
        $this->buildTree([$planted]);
        $cleaner = $this->seamedCleaner();
        $logger = $this->captureLogs();

        $cleaner->clean($target, '/.tent-trash/x');

        $this->assertStringEqualsFile($planted, 'content');
        $this->assertSame([], $cleaner->renames);
        $this->assertSame([], $logger->lines);
    }

    public function reservedTargetProvider(): array
    {
        return [
            'collection' => ['collection', '/.tent-trash/GET'],
            'entity' => ['entity', '/.tent-trash/x/GET'],
        ];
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
}
