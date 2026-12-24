<?php

namespace Tent\Service;

use Tent\Configuration;
use Tent\Exceptions\FileNotFoundException;
use Tent\Exceptions\InvalidConfigurationException;

/**
 * Loads the declarative configuration format written by the setup wizard
 * (`configuration.json`) and registers its rules.
 *
 * The file is shaped as `{"rules": [ ... ]}`, where each entry in `rules` is
 * exactly the params array {@see Configuration::buildRule()} already accepts
 * (`handler`, `matchers`, `middlewares`, `name`, etc., including the existing
 * `'class'` escape hatch for custom handler/middleware implementations). No
 * new schema language is introduced: the setup endpoint never generates
 * executable PHP from submitted data.
 */
final class ConfigurationLoader
{
    /**
     * Loads the configuration file at the given path and registers one rule
     * per entry in its `rules` array, via {@see Configuration::buildRule()}.
     *
     * @param string $path Path of the `configuration.json` file to load.
     * @return void
     * @throws FileNotFoundException If the file does not exist or is not a regular file.
     * @throws InvalidConfigurationException If the file's content fails to decode as
     *                                        JSON, or does not decode to `{"rules": [...]}`.
     */
    public static function loadFromFile(string $path): void
    {
        if (!file_exists($path) || !is_file($path)) {
            throw new FileNotFoundException("File not found: " . $path);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (!is_array($decoded) || !isset($decoded['rules']) || !is_array($decoded['rules'])) {
            throw new InvalidConfigurationException(
                "Invalid configuration file (expected an object with a 'rules' array): " . $path
            );
        }

        foreach ($decoded['rules'] as $ruleParams) {
            if (!is_array($ruleParams)) {
                throw new InvalidConfigurationException(
                    "Invalid configuration file (each entry in 'rules' must be an object): " . $path
                );
            }

            Configuration::buildRule($ruleParams);
        }
    }
}
