<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Service\ConfigurationLock;
use Tent\Tests\Support\Utils\FileSystemUtils;

class ConfigurationLockTest extends TestCase
{
    private string $configurationDir;

    protected function setUp(): void
    {
        $this->configurationDir = sys_get_temp_dir() . '/configuration_lock_test_' . uniqid();
        mkdir($this->configurationDir);
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->configurationDir);
    }

    public function testIsConfiguredReturnsFalseWhenNeitherFileExists(): void
    {
        $lock = new ConfigurationLock($this->configurationDir);

        $this->assertFalse($lock->isConfigured());
    }

    public function testIsConfiguredReturnsTrueWhenLockMarkerExists(): void
    {
        file_put_contents($this->configurationDir . '/.configured', '{"configuredAt":"x","method":"setup-wizard"}');

        $lock = new ConfigurationLock($this->configurationDir);

        $this->assertTrue($lock->isConfigured());
    }

    public function testIsConfiguredReturnsFalseWhenLegacyConfigFileIsEmpty(): void
    {
        file_put_contents($this->configurationDir . '/configure.php', '');

        $lock = new ConfigurationLock($this->configurationDir);

        $this->assertFalse($lock->isConfigured());
    }

    public function testIsConfiguredReturnsTrueAndBackfillsMarkerWhenLegacyConfigFileIsNonEmpty(): void
    {
        file_put_contents($this->configurationDir . '/configure.php', '<?php // some rule');

        $lock = new ConfigurationLock($this->configurationDir);

        $this->assertTrue($lock->isConfigured());

        $markerPath = $this->configurationDir . '/.configured';
        $this->assertFileExists($markerPath);

        $marker = json_decode((string) file_get_contents($markerPath), true);
        $this->assertSame('backfill', $marker['method']);
        $this->assertArrayHasKey('configuredAt', $marker);
    }

    public function testBackfillMarkerIsWrittenExactlyOnce(): void
    {
        file_put_contents($this->configurationDir . '/configure.php', '<?php // some rule');

        $lock = new ConfigurationLock($this->configurationDir);

        $this->assertTrue($lock->isConfigured());
        $firstWriteTime = filemtime($this->configurationDir . '/.configured');

        // A second call must not rewrite the marker: the lock marker's mere
        // presence is authoritative from the first call onward.
        clearstatcache();
        $this->assertTrue($lock->isConfigured());
        $secondWriteTime = filemtime($this->configurationDir . '/.configured');

        $this->assertSame($firstWriteTime, $secondWriteTime);
    }

    public function testLockMarkerPathIsInsideConfigurationDir(): void
    {
        $lock = new ConfigurationLock($this->configurationDir);

        $this->assertSame($this->configurationDir . '/.configured', $lock->lockMarkerPath());
    }
}
