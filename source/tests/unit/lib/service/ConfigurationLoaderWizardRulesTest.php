<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Configuration;
use Tent\Middlewares\Middleware;
use Tent\RequestHandlers\RequestHandler;
use Tent\Service\ConfigurationLoader;

/**
 * Ensures the rules written by the setup wizard load and build in the backend.
 *
 * The fixture is kept byte-identical to `frontend/spec/fixtures/wizard_rules.json`.
 */
class ConfigurationLoaderWizardRulesTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/../../../fixtures/setup/wizard_rules.json';

    protected function setUp(): void
    {
        Configuration::reset();
    }

    protected function tearDown(): void
    {
        Configuration::reset();
    }

    public function testEveryWizardRuleBuildsItsHandler(): void
    {
        ConfigurationLoader::loadFromFile(self::FIXTURE);

        $rules = Configuration::getRules();

        // 8 rules from the fixture, plus the trailing missing-request rule
        $this->assertCount(9, $rules);

        foreach ($rules as $rule) {
            $this->assertInstanceOf(RequestHandler::class, $rule->handler());
        }
    }

    public function testEveryWizardMiddlewareBuildsAsItsDeclaredClass(): void
    {
        $configuration = json_decode(file_get_contents(self::FIXTURE), true);

        $this->assertCount(8, $configuration['rules']);

        foreach ($configuration['rules'] as $rule) {
            foreach ($rule['middlewares'] as $attributes) {
                $this->assertInstanceOf($attributes['class'], Middleware::build($attributes));
            }
        }
    }
}
