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

class CacheDirCleanerOrphanSweepClaimRaceTest extends TestCase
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

    public function testClaimsOrphanUnderAFreshEntryName()
    {
        $this->plantEntry(self::OLD);
        $cleaner = $this->cleaner();

        $cleaner->clean('entity', '/users');

        $this->assertCount(1, $cleaner->renames);
        [$from, $to] = $cleaner->renames[0];
        $this->assertSame($this->trashDir . '/' . self::OLD, $from);
        $this->assertMatchesRegularExpression(
            '#^' . preg_quote($this->trashDir . '/' . self::NOW . '.', '#') . '[0-9a-f]{16}$#',
            $to
        );
    }

    public function testOrphanClaimedByAnotherSweeperIsSilent()
    {
        $this->plantEntry(self::OLD);
        $logger = $this->captureLogs();
        $cleaner = $this->cleaner(function (string $from): bool {
            FileSystemUtils::removeDirRecursive($from);

            return false;
        });

        $cleaner->clean('entity', '/users');

        $this->assertCount(1, $cleaner->renames);
        $this->assertSame([], $this->trashEntries());
        $this->assertSame([], $logger->lines);
    }

    public function testTriesNextOrphanAfterLosingAClaim()
    {
        $third = '1699990002.0000000000000003';
        $this->plantEntry(self::OLD);
        $this->plantEntry(self::OTHER_OLD);
        $this->plantEntry($third);
        $logger = $this->captureLogs();
        $cleaner = $this->cleaner(function (string $from, string $to): bool {
            if (basename($from) === self::OLD) {
                FileSystemUtils::removeDirRecursive($from);

                return false;
            }

            return rename($from, $to);
        });

        $cleaner->clean('entity', '/users');

        $this->assertCount(2, $cleaner->renames);
        $this->assertSame([$third], $this->trashEntries());
        $this->assertSame([$this->sweptLine(self::OTHER_OLD)], $logger->lines);
    }

    public function testClaimFailureIsLoggedAndStopsTheSweep()
    {
        $this->plantEntry(self::OLD);
        $this->plantEntry(self::OTHER_OLD);
        $logger = $this->captureLogs();
        $cleaner = $this->cleaner(fn (): bool => false);

        $cleaner->clean('entity', '/users');

        $this->assertCount(1, $cleaner->renames);
        $this->assertSame([self::OLD, self::OTHER_OLD], $this->trashEntries());
        $this->assertSame([[
            'warn',
            'cache trash orphan claim failed — entry: ' . self::OLD . ', reason: unknown error'
        ]], $logger->lines);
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
