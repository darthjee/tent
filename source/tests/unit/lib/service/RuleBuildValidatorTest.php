<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Configuration;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Service\RuleBuildValidator;

class RuleBuildValidatorTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::reset();
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        Configuration::reset();
        Logger::setInstance(new LoggerInstance());
    }

    public function testReturnsNoFailuresForBuildableRulesAndRegistersNone(): void
    {
        $registered = count(Configuration::getRules());

        $failures = (new RuleBuildValidator())->validate([$this->validRule()]);

        $this->assertSame([], $failures);
        $this->assertCount($registered, Configuration::getRules());
    }

    public function testReportsEveryFailingRuleByItsPosition(): void
    {
        $failures = (new RuleBuildValidator())->validate([
            'a' => ['handler' => ['type' => 'unknown']],
            'b' => $this->validRule(),
            'c' => ['handler' => ['type' => 'proxy'], 'matchers' => [['type' => 'unknown']]],
        ]);

        $this->assertSame([
            ['rule' => 0, 'message' => 'Unknown handler type: unknown'],
            ['rule' => 2, 'message' => "Unknown matcher type 'unknown'."],
        ], $failures);
    }

    public function testLogsAndHidesTheMessageOfOtherErrors(): void
    {
        $logger = $this->createMock(LoggerInstance::class);
        $logger->expects($this->once())
            ->method('log')
            ->with($this->stringContains('Tent\\Unknown'), 'warn');
        Logger::setInstance($logger);

        $failures = (new RuleBuildValidator())->validate([['handler' => ['class' => 'Tent\\Unknown']]]);

        $this->assertSame([['rule' => 0, 'message' => 'rule could not be built']], $failures);
    }

    private function validRule(): array
    {
        return [
            'handler' => ['type' => 'proxy', 'host' => 'http://api:80'],
            'matchers' => [['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']],
        ];
    }
}
