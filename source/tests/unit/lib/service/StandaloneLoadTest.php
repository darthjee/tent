<?php

namespace Tent\Tests\Service;

use PHPUnit\Framework\TestCase;

/**
 * The classes handling request failures are required before loader.php and must
 * work even when the failure happens inside the loader, so they cannot depend on
 * any other class at load time.
 *
 * The test runs a bare PHP process, as the test bootstrap would hide a missing
 * dependency.
 */
class StandaloneLoadTest extends TestCase
{
    private const SERVICE_DIR = __DIR__ . '/../../../../source/lib/service';

    public function testFailureHandlingClassesLoadWithoutAnyDependency()
    {
        $code = $this->requireService('ServerErrorResponder.php')
            . $this->requireService('OutputGuard.php')
            . 'new \Tent\Service\ServerErrorResponder();'
            . 'new \Tent\Service\OutputGuard();'
            . "echo 'ok';";

        exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code) . ' 2>&1', $output, $status);

        $this->assertSame(['ok'], $output);
        $this->assertSame(0, $status);
    }

    private function requireService(string $file): string
    {
        return 'require ' . var_export(self::SERVICE_DIR . '/' . $file, true) . ';';
    }
}
