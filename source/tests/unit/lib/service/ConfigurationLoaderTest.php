<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Configuration;
use Tent\Exceptions\FileNotFoundException;
use Tent\Exceptions\InvalidConfigurationException;
use Tent\Models\Request;
use Tent\Service\ConfigurationLoader;
use Tent\Tests\Support\Utils\FileSystemUtils;

class ConfigurationLoaderTest extends TestCase
{
    private string $configurationDir;

    protected function setUp(): void
    {
        Configuration::reset();
        $this->configurationDir = sys_get_temp_dir() . '/configuration_loader_test_' . uniqid();
        mkdir($this->configurationDir);
    }

    protected function tearDown(): void
    {
        Configuration::reset();
        FileSystemUtils::removeDirRecursive($this->configurationDir);
    }

    public function testLoadFromFileRegistersEachRule(): void
    {
        $path = $this->writeConfiguration([
            'rules' => [
                [
                    'name' => 'static-assets',
                    'handler' => [
                        'type' => 'static',
                        'location' => $this->configurationDir,
                    ],
                    'matchers' => [
                        ['method' => 'GET', 'uri' => '/assets', 'type' => 'begins_with'],
                    ],
                ],
            ],
        ]);

        ConfigurationLoader::loadFromFile($path);

        $rule = Configuration::getRule('static-assets');
        $request = new Request(['requestMethod' => 'GET', 'requestPath' => '/assets/app.js']);
        $this->assertTrue($rule->match($request));
    }

    public function testLoadFromFileRegistersSameRulesConfigurationBuildRuleWould(): void
    {
        $ruleParams = [
            'name' => 'api',
            'handler' => ['type' => 'proxy', 'host' => 'http://api:80'],
            'matchers' => [['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']],
        ];
        $path = $this->writeConfiguration(['rules' => [$ruleParams]]);

        ConfigurationLoader::loadFromFile($path);
        $loadedRules = Configuration::getRules();

        Configuration::reset();
        Configuration::buildRule($ruleParams);
        $builtRules = Configuration::getRules();

        $this->assertCount(count($builtRules), $loadedRules);
        $this->assertSame('api', $loadedRules[0]->name());
    }

    public function testLoadFromFileThrowsOnMissingFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        ConfigurationLoader::loadFromFile($this->configurationDir . '/missing.json');
    }

    public function testLoadFromFileThrowsOnMalformedJson(): void
    {
        $path = $this->configurationDir . '/configuration.json';
        file_put_contents($path, '{not valid json');

        $this->expectException(InvalidConfigurationException::class);

        ConfigurationLoader::loadFromFile($path);
    }

    public function testLoadFromFileThrowsWhenRulesKeyIsMissing(): void
    {
        $path = $this->writeConfiguration(['notRules' => []]);

        $this->expectException(InvalidConfigurationException::class);

        ConfigurationLoader::loadFromFile($path);
    }

    public function testLoadFromFileThrowsWhenDecodedToANonObject(): void
    {
        $path = $this->configurationDir . '/configuration.json';
        file_put_contents($path, '"just a string"');

        $this->expectException(InvalidConfigurationException::class);

        ConfigurationLoader::loadFromFile($path);
    }

    private function writeConfiguration(array $content): string
    {
        $path = $this->configurationDir . '/configuration.json';
        file_put_contents($path, (string) json_encode($content));

        return $path;
    }
}
