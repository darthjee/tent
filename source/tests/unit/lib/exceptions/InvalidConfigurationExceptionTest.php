<?php

namespace Tent\Tests\Exceptions;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Exceptions\InvalidConfigurationException;

class InvalidConfigurationExceptionTest extends TestCase
{
    public function testIsThrowableWithAMessage(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('bad configuration');

        throw new InvalidConfigurationException('bad configuration');
    }

    public function testExtendsException(): void
    {
        $exception = new InvalidConfigurationException('bad configuration');

        $this->assertInstanceOf(\Exception::class, $exception);
    }
}
